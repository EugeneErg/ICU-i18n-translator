<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\PartiallyTranslatedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Plural\PluralRules;
use EugeneErg\IcuI18nTranslator\Plural\SampledVariant;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;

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
     * Translation of a slot, or of the nearest slot it falls back to.
     */
    public function findSlot(GroupId $groupId, string $slot, string $locale): Translate|null
    {
        foreach (SlotKey::fallbacks($slot) as $key) {
            $translate = $this->readTranslates->findByGroup(groupId: $groupId, key: $key, locale: $locale);

            if ($translate !== null) {
                return $translate;
            }
        }

        return null;
    }

    /**
     * The variant in the language of the group, linked to the group.
     */
    public function source(Group $group, string $key, Types $variant): Translate
    {
        $linked = $this->readTranslates->findByGroup(groupId: $group->id, key: $key, locale: $group->locale);

        if ($linked !== null) {
            return $linked;
        }

        $source = $this->store((string) $variant, $group->locale);
        $this->links->create(groupId: $group->id, translateId: $source->id, key: $key);

        return $source;
    }

    /**
     * The variant in $locale: stored, or machine translated and stored.
     * The language of the group itself is never sent to a provider.
     *
     * @param Markup|null $markup the markup of the text, when it is XML
     *
     * @throws TranslatorExceptionInterface
     */
    public function variant(Group $group, string $key, Types $variant, string $locale, Markup|null $markup = null): Translate
    {
        $source = $this->source($group, $key, $variant);

        if ($locale === $group->locale) {
            return $source;
        }

        $existing = $this->readTranslates->findByGroup(groupId: $group->id, key: $key, locale: $locale);

        if ($existing !== null) {
            return $existing;
        }

        $translated = $this->variantTranslator->translate($variant, $group->locale, $locale, $group->context, $markup);

        return $this->link($group, $key, $translated, $locale, $source);
    }

    /**
     * A plural form of $locale that the message has not ("1@plural:count=few"), machine translated from its variant
     * written with a number of the form (see SampledVariant) and stored; null when the variant cannot be written so,
     * or the translation lost the number: the slot then keeps the translation of the variant it comes from.
     *
     * @param Types $variant the variant of the slot's base key
     *
     * @throws TranslatorExceptionInterface
     */
    public function slot(Group $group, string $slot, Types $variant, string $locale, Markup|null $markup = null): Translate|null
    {
        $existing = $this->readTranslates->findByGroup(groupId: $group->id, key: $slot, locale: $locale);

        if ($existing !== null || $locale === $group->locale) {
            return $existing;
        }

        $sampled = SampledVariant::of($variant, $slot, $locale, $this->pluralRules);
        $translated = $sampled?->restore($this->variantTranslator->translate($sampled->types, $group->locale, $locale, $group->context, $markup));

        return $translated === null ? null : $this->link($group, $slot, $translated, $locale, $this->source($group, SlotKey::base($slot), $variant));
    }

    /**
     * An imported translation of a slot, stored as $mode says who it is from.
     */
    public function import(Group $group, string $slot, Types $translated, string $locale, Types $sourceVariant, ImportMode $mode): Translate
    {
        $stored = $this->readTranslates->findByGroup(groupId: $group->id, key: $slot, locale: $locale);

        if ($mode === ImportMode::Manual || ($mode === ImportMode::Changes && $stored?->pattern !== (string) $translated)) {
            return $this->replace($group, $slot, $translated, $locale, $sourceVariant);
        }

        if ($mode === ImportMode::Changes || ($stored !== null && ($this->readTranslates->groupLinksByKey($group->id, $locale)[$slot] ?? null)?->sourceId === null)) {
            return $stored; // the same text keeps who made it; a person's translation stays
        }

        $source = $this->source($group, SlotKey::base($slot), $sourceVariant);
        $this->links->deleteByGroupId($group->id, $slot, $locale);

        return $this->link($group, $slot, $translated, $locale, $source);
    }

    /**
     * Stores a translation written by a person instead of the current one.
     * It is linked without a source, which marks it as not machine made.
     */
    public function replace(Group $group, string $slot, Types $translated, string $locale, Types $sourceVariant): Translate
    {
        $this->source($group, SlotKey::base($slot), $sourceVariant);
        $this->links->deleteByGroupId($group->id, $slot, $locale);
        $translate = $this->store((string) $translated, $locale);
        $this->links->create(groupId: $group->id, translateId: $translate->id, key: $slot);

        return $translate;
    }

    /**
     * Translates every missing variant at once: one provider request per source
     * language and context, and the same text is sent only once.
     *
     * An item of a derived slot ("1@plural:count=few") carries the variant of its base key: it is sent written
     * with a number of its form (see slot()).
     *
     * @param list<array{group: Group, key: string, variant: Types}> $items
     * @param Markup|null $markup the markup of the texts, when they are XML
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateMissing(array $items, string $locale, Markup|null $markup = null): void
    {
        $buckets = [];

        foreach ($items as $item) {
            if ($item['group']->locale === $locale
                || $this->readTranslates->findByGroup(groupId: $item['group']->id, key: $item['key'], locale: $locale) !== null) {
                continue;
            }

            // a plural form the message has not goes with a number of the form, or not at all (see slot())
            $sampled = SlotKey::isDerived($item['key']) ? SampledVariant::of($item['variant'], $item['key'], $locale, $this->pluralRules) : null;

            if (SlotKey::isDerived($item['key']) && $sampled === null) {
                continue;
            }

            $text = $sampled === null ? $item['variant'] : $sampled->types;
            $bucket = $item['group']->locale . "\0" . $item['group']->context;
            $buckets[$bucket]['fromLocale'] = $item['group']->locale;
            $buckets[$bucket]['context'] = $item['group']->context;
            $buckets[$bucket]['texts'][(string) $text] = $text;
            $buckets[$bucket]['items'][] = ['item' => $item, 'text' => (string) $text, 'sampled' => $sampled];
        }

        foreach ($buckets as $bucket) {
            $texts = array_keys($bucket['texts']);

            try {
                $translations = $this->variantTranslator->translateMany(array_values($bucket['texts']), $bucket['fromLocale'], $locale, $bucket['context'], $markup);
            } catch (PartiallyTranslatedException $partial) {
                // what no provider translated stays untranslated: asked again on its own when its message is read
                $translations = $partial->translated;
            } catch (TranslationFailedException $failure) {
                // a lone text no provider translates is that text's; nothing of a batch, the providers' (down, out of
                // their quota): the call fails rather than ask again for every text
                if (count($texts) > 1) {
                    throw $failure;
                }

                $translations = [];
            }

            $translated = [];

            foreach ($translations as $index => $types) {
                $translated[$texts[$index]] = $types;
            }

            foreach ($bucket['items'] as ['item' => $item, 'text' => $text, 'sampled' => $sampled]) {
                if (!isset($translated[$text])) {
                    continue;
                }

                $types = $sampled === null ? $translated[$text] : $sampled->restore($translated[$text]);

                if ($types !== null) {
                    $source = $this->source($item['group'], SlotKey::base($item['key']), $item['variant']);
                    $this->link($item['group'], $item['key'], $types, $locale, $source);
                }
            }
        }
    }

    public function link(Group $group, string $key, Types $translated, string $locale, Translate $source): Translate
    {
        $translate = $this->store((string) $translated, $locale);
        $this->links->create(groupId: $group->id, translateId: $translate->id, key: $key, sourceId: $source->id);

        return $translate;
    }

    private function store(string $pattern, string $locale): Translate
    {
        return $this->readTranslates->find(pattern: $pattern, locale: $locale)
            ?? $this->writeTranslates->create(pattern: $pattern, locale: $locale);
    }
}
