<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Plural\WiderForms;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\MissingVariant;
use EugeneErg\IcuI18nTranslator\Translation\SourceVariant;
use EugeneErg\IcuI18nTranslator\Translation\StoredTranslations;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\Translation\VariantTranslator;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * Formats a message in another language, translating and remembering what is missing.
 *
 * @internal
 */
final readonly class MessageService
{
    public function __construct(
        private ReadGroupRepositoryInterface $readGroups,
        private WriteGroupRepositoryInterface $writeGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private TranslationMemory $memory,
        private MessageChain $messageChain,
        private VariantTranslator $variantTranslator,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
        private WiderForms $widerForms = new WiderForms(),
    ) {
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function translateText(string $text, string $toLocale, string|null $fromLocale, string|null $context): string
    {
        return $this->translateMessage($this->icu->quote($text), [], $toLocale, $fromLocale, $context);
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateMessage(
        string $pattern,
        array $values,
        string $toLocale,
        string|null $fromLocale,
        string|null $context,
    ): string {
        $types = $this->icu->parse($pattern);
        $cases = $this->icu->cases($types);
        // the slot follows the plural rules of the target language; its base key is the variant to translate
        $slot = $this->icu->format($toLocale, (string) $this->localeVariator->forLocale($cases->variator, $toLocale), $values);
        $key = SlotKey::base($slot);
        $variant = $cases->types[$key];
        $group = $this->group($types, $fromLocale, $context);

        if ($group === null && $fromLocale === null) {
            // an unknown message in an unknown language: maybe the text is a stored translation
            $known = $this->readTranslates->findByPattern((string) $variant);

            if ($known === null) {
                return $this->translateDetected($types, $cases, $key, $variant, $values, $toLocale, $context);
            }

            $fromLocale = $known->locale;
        }

        $group ??= $this->create($types, $cases, $fromLocale, $context);
        $stored = $this->memory->open([$group], [$toLocale]);

        if ($stored->find($group, $slot, $toLocale) === null) {
            $this->translate($stored, $group, $slot, $cases, $toLocale);
        }

        return $this->icu->format($toLocale, $stored->find($group, $slot, $toLocale)->pattern ?? (string) $variant, $values);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function translate(StoredTranslations $stored, Group $group, string $slot, Cases $cases, string $locale): void
    {
        $key = SlotKey::base($slot);
        $variant = $cases->types[$key];

        if ($group->locale === $locale) {
            $stored->source($group, $key, $variant);
            $stored->flush();

            return;
        }

        // the whole message first, the needed variant alone if no provider of messages could
        $this->messageChain->translate($stored, [new MissingVariant($group, $key, $variant)], $locale);

        $wider = $this->widerForms->of($cases, $group->locale, $locale);

        // a plural form that the message has not, then the variant it comes from
        foreach ($slot === $key ? [$key] : [$slot, $key] as $missing) {
            if ($stored->find($group, $slot, $locale) === null) {
                $failures = $this->memory->translateMissing($stored, [new MissingVariant($group, $missing, $variant, like: WiderForms::like($wider, $cases, $missing))], $locale);

                if ($failures !== []) {
                    throw $failures[$group->id->value];
                }
            }
        }
    }

    private function group(Types $types, string|null $locale, string|null $context): Group|null
    {
        return $this->readGroups->findByKeys([new GroupKey((string) $types, $context)], $locale)[0] ?? null;
    }

    private function create(Types $types, Cases $cases, string $locale, string|null $context): Group
    {
        return $this->writeGroups->createMany([new NewGroup((string) $types, (string) $cases->variator, $locale, $context)])[0];
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    private function translateDetected(
        Types $types,
        Cases $cases,
        string $key,
        Types $variant,
        array $values,
        string $toLocale,
        string|null $context,
    ): string {
        $result = $this->variantTranslator->translate([new SourceVariant($variant, $context)], null, $toLocale);

        if ($result->failures !== []) {
            throw $result->failures[0];
        }

        $fromLocale = (string) $result->locales[0];
        $group = $this->group($types, $fromLocale, $context) ?? $this->create($types, $cases, $fromLocale, $context);
        $stored = $this->memory->open([$group], [$toLocale]);

        if ($fromLocale === $toLocale) {
            $stored->source($group, $key, $variant);
        } elseif (isset($this->widerForms->of($cases, $fromLocale, $toLocale)[$key])) {
            // now that the language is known: the text is for one number of the form, the form has more
            $this->translate($stored, $group, $key, $cases, $toLocale);
        } else {
            $stored->writeMachine($group, $key, $result->types[0], $toLocale, $variant);
        }

        $stored->flush();

        return $this->icu->format($toLocale, $stored->find($group, $key, $toLocale)->pattern ?? (string) $variant, $values);
    }
}
