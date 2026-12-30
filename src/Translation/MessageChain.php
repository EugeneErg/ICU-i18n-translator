<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\PluralRules;
use EugeneErg\IcuI18nTranslator\Plural\SampledVariant;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Plural\WiderForms;
use EugeneErg\IcuI18nTranslator\Services\IcuMessages;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use Exception;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function count;
use function is_string;

/**
 * Asks the providers of whole messages, in order, for the messages that miss
 * variants in a language. An answer is stored only when it fits the message (the
 * same arguments and selectors, the plural forms of the language, the markup of
 * every variant when the text is XML, the names of the glossary); what no provider translated is left to the
 * variant path.
 *
 * @internal
 */
final readonly class MessageChain
{
    /**
     * @param MessageTranslatorInterface[] $providers
     */
    public function __construct(
        private array $providers,
        private TranslatedMessageMapper $mapper,
        private IcuMessages $icu,
        private MarkedText $marked = new MarkedText(),
        private Glossary $glossary = new Glossary(),
        private Words $words = new Words(),
        private WiderForms $widerForms = new WiderForms(),
        private LocaleVariator $localeVariator = new LocaleVariator(),
        private PluralRules $pluralRules = new PluralRules(),
        private ProviderChain $texts = new ProviderChain([]),
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * @param list<MissingVariant> $items
     * @param Markup|null $markup the markup of the texts, when they are XML
     */
    public function translate(StoredTranslations $stored, array $items, string $locale, Markup|null $markup = null): void
    {
        if ($this->providers === []) {
            return;
        }

        $pending = [];

        foreach ($items as $item) {
            $group = $item->group;

            if ($group->locale !== $locale && !isset($pending[$group->locale][$group->id->value])) {
                $missing = $this->missing($stored, $group, $locale);

                if ($missing !== []) {
                    $pending[$group->locale][$group->id->value] = ['item' => $item, 'missing' => $missing];
                }
            }
        }

        foreach ($pending as $fromLocale => $messages) {
            $this->ask($stored, $fromLocale, $locale, array_values($messages), $markup);
        }
    }

    /**
     * Variants of the message not stored in $locale, by key.
     *
     * @return array<array-key, Types>
     */
    private function missing(StoredTranslations $stored, Group $group, string $locale): array
    {
        return array_diff_key($this->icu->cases($this->icu->parse($group->originalPattern))->types, $stored->of($group, $locale));
    }

    /**
     * @param list<array{item: MissingVariant, missing: array<array-key, Types>}> $items
     */
    private function ask(StoredTranslations $stored, string $fromLocale, string $toLocale, array $items, Markup|null $markup): void
    {
        // ids of the request, not of the storage: they mean nothing outside it and never turn into numbers
        $items = array_combine(array_map(static fn (int $index): string => 'm' . ($index + 1), array_keys($items)), $items);

        foreach ($this->providers as $provider) {
            if ($items === []) {
                return;
            }

            try {
                if (!$provider->canTranslate($toLocale, $fromLocale)) {
                    continue;
                }
            } catch (Exception $exception) {
                $this->report($provider, $fromLocale, $toLocale, $exception);

                continue; // it cannot be asked now
            }

            $messages = [];

            foreach ($items as $id => ['item' => $item]) {
                $words = $this->words->ofAll($this->icu->cases($this->icu->parse($item->group->originalPattern))->types, $markup);
                $messages[$id] = new SourceMessage(
                    $item->group->originalPattern,
                    $item->group->context,
                    $item->notes === [] ? null : implode("\n", $item->notes),
                    $item->keys,
                    $this->glossary->termsIn($words, $toLocale),
                    $this->glossary->namesIn($words),
                );
            }

            try {
                $answers = $provider->translateMessages($messages, $fromLocale, $toLocale);
            } catch (Exception $exception) {
                $this->report($provider, $fromLocale, $toLocale, $exception);

                continue; // the next provider, then the variant path
            }

            foreach ($answers as $id => $answer) {
                if (isset($items[$id]) && $this->store($stored, $items[$id]['item']->group, $items[$id]['missing'], $answer, $toLocale, $markup)) {
                    unset($items[$id]);
                }
            }

            $stored->flush();
        }
    }

    /**
     * The next provider hides the failure: an expired key would stay unknown.
     */
    private function report(MessageTranslatorInterface $provider, string $from, string $to, Exception $exception): void
    {
        $this->logger->warning('Translation provider {provider} failed ({from} to {to}): {message}', [
            'provider' => $provider::class,
            'from' => $from,
            'to' => $to,
            'message' => $exception->getMessage(),
            'exception' => $exception,
        ]);
    }

    /**
     * @param array<array-key, Types> $missing
     *
     * @return bool whether the answer fits the message
     */
    private function store(StoredTranslations $stored, Group $group, array $missing, string $answer, string $locale, Markup|null $markup): bool
    {
        try {
            $original = $this->icu->parse($group->originalPattern);
            $slots = $this->mapper->map($original, $this->icu->parse($answer), $locale);
        } catch (Exception) {
            return false; // not a message
        }

        if (is_string($slots)) {
            return false;
        }

        $cases = $this->icu->cases($original);
        $variants = $cases->types;

        foreach ($slots as $slot => $types) {
            $variant = $variants[SlotKey::base((string) $slot)];

            if ($markup !== null && $this->marked->difference($variant, $types, $markup) !== null) {
                return false;
            }

            if (array_diff($this->glossary->namesIn($this->words->of($variant, $markup)), $this->glossary->namesIn($this->words->of($types, $markup))) !== []) {
                return false;
            }
        }

        // a text that lost an argument ("The winners are chosen" for "# winners are chosen"), or "Delete this file?" for
        // a form that is 21 files too: the variants path has them translated, and checks them, when there is a provider
        // of texts; without one, such a text is better than none
        $checked = $this->texts->canTranslate($locale, $group->locale);
        $oneNumber = $checked ? $this->widerForms->of($cases, $group->locale, $locale) : [];
        $paths = $checked ? $this->localeVariator->paths($this->localeVariator->forLocale($cases->variator, $locale)) : [];

        foreach ($slots as $slot => $types) {
            $slot = (string) $slot;
            $key = SlotKey::base($slot);

            if (isset($oneNumber[$slot]) && !$this->showsNumbers($types, $oneNumber[$slot])) {
                continue;
            }

            if ($checked && $this->losesArgument($variants[$key], $types, $paths[$slot] ?? [], $locale)) {
                continue;
            }

            if (isset($missing[$key])) { // what a person wrote stays, with its plural forms
                $stored->writeMachine($group, $slot, $types, $locale, $missing[$key]);
            }
        }

        return true;
    }

    /**
     * Whether the translation does not show an argument its variant shows. The number of a plural may be left out where
     * it is one number: German "Eine Datei" for "# file", the Arabic dual.
     *
     * @param array<string, string> $path the choices that lead to the variant, by dimension
     */
    private function losesArgument(Types $variant, Types $translated, array $path, string $locale): bool
    {
        foreach (array_diff($variant->getAllVariables(), $translated->getAllVariables()) as $argument) {
            $isOneNumber = false;

            foreach ($path as $dimension => $choice) {
                [$type, $name] = explode('|', $dimension, 2);
                $isOneNumber = $isOneNumber || (
                    ($type === 'plural' || $type === 'selectordinal')
                    && SlotKey::argument($name) === $argument
                    && (str_starts_with($choice, '=') || count($this->pluralRules->samples($locale, $type)[$choice] ?? []) === 1)
                );
            }

            if (!$isOneNumber) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $form the slot of a wider form, with the plurals whose number the text has to show
     */
    private function showsNumbers(Types $types, string $form): bool
    {
        foreach (SlotKey::parts($form) as [, $name]) {
            if (!SampledVariant::showsNumber($types, $name)) {
                return false;
            }
        }

        return true;
    }
}
