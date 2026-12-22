<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Plural\PluralRules;
use EugeneErg\IcuI18nTranslator\Plural\SampledVariant;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function implode;

/**
 * Stored translations of message variants: reuse what exists, translate what is missing.
 *
 * @internal
 */
final readonly class TranslationMemory
{
    public function __construct(
        private ReadTranslateRepositoryInterface $readTranslates,
        private WriteTranslateRepositoryInterface $writeTranslates,
        private WriteGroupTranslateRepositoryInterface $links,
        private VariantTranslator $variantTranslator,
        private PluralRules $pluralRules = new PluralRules(),
    ) {
    }

    /**
     * @param array{types: Types, items: non-empty-list<array{item: MissingVariant, sampled: SampledVariant|null}>} $text
     */
    private static function variant(array $text): SourceVariant
    {
        $notes = [];
        $keys = [];

        foreach ($text['items'] as ['item' => $item]) {
            $notes = [...$notes, ...$item->notes];
            $keys = [...$keys, ...$item->keys];
        }

        return new SourceVariant(
            $text['types'],
            $text['items'][0]['item']->group->context,
            $notes === [] ? null : implode("\n", array_unique($notes)),
            array_values(array_unique($keys)),
        );
    }

    /**
     * Whether a variant that could not be translated as the form of another one is to be translated itself. A form the
     * message has not is not: empty, it uses the translation of its variant.
     */
    private static function fitsAsItIs(MissingVariant $item): bool
    {
        return $item->like !== null && !SlotKey::isDerived($item->slot);
    }

    /**
     * @param list<Group> $groups
     * @param list<string> $locales
     */
    public function open(array $groups, array $locales): StoredTranslations
    {
        return new StoredTranslations($this->readTranslates, $this->writeTranslates, $this->links, $groups, $locales);
    }

    /**
     * Translates every slot that is not stored yet at once: one request per source language, and the same text in the
     * same context only once. The language of a message itself is never sent to a provider.
     *
     * A plural form that the message has not goes written with a number of the form (see SampledVariant). When it
     * cannot be written so, or the translation lost the number, the slot stays empty: it keeps the translation of the
     * variant it comes from. A variant for one number of a form that has more in $locale goes as that form of the
     * variant with the number; when that fails, as it is.
     *
     * @param list<MissingVariant> $items
     * @param Markup|null $markup the markup of the texts, when they are XML
     *
     * @return array<string, TranslationFailedException> why a message has no translation of a variant, by group id
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateMissing(StoredTranslations $stored, array $items, string $locale, Markup|null $markup = null): array
    {
        $requests = [];
        $again = [];

        foreach ($items as $item) {
            $group = $item->group;

            if ($group->locale === $locale || isset($stored->of($group, $locale)[$item->slot])) {
                continue;
            }

            ['slot' => $form, 'variant' => $variant] = $item->like ?? ['slot' => $item->slot, 'variant' => $item->variant];
            $sampled = SlotKey::isDerived($form) ? SampledVariant::of($variant, $form, $locale, $this->pluralRules) : null;

            if ($sampled === null && SlotKey::isDerived($item->slot)) {
                continue;
            }

            $types = $sampled === null ? $item->variant : $sampled->types;
            $text = $group->context . "\0" . $types;
            $requests[$group->locale][$text]['types'] = $types;
            $requests[$group->locale][$text]['items'][] = ['item' => $item, 'sampled' => $sampled];
        }

        $failures = [];

        foreach ($requests as $fromLocale => $texts) {
            $texts = array_values($texts);
            $translated = $this->variantTranslator->translate(array_map(self::variant(...), $texts), $fromLocale, $locale, $markup);

            foreach ($texts as $index => $text) {
                foreach ($text['items'] as ['item' => $item, 'sampled' => $sampled]) {
                    if (!isset($translated->types[$index])) {
                        if (self::fitsAsItIs($item)) {
                            $again[] = $item->asItIs();
                        } elseif ($sampled === null) {
                            $failures[$item->group->id->value] = $translated->failures[$index];
                        }

                        continue;
                    }

                    $types = $sampled === null ? $translated->types[$index] : $sampled->restore($translated->types[$index]);

                    if ($types !== null) {
                        $stored->writeMachine($item->group, $item->slot, $types, $locale, $item->variant);
                    } elseif (self::fitsAsItIs($item)) {
                        $again[] = $item->asItIs();
                    }
                }
            }

            $stored->flush();
        }

        return $again === [] ? $failures : $failures + $this->translateMissing($stored, $again, $locale, $markup);
    }
}
