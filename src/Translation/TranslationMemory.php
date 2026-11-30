<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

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
     * @throws TranslatorExceptionInterface
     */
    public function variant(Group $group, string $key, Types $variant, string $locale): Translate
    {
        $source = $this->source($group, $key, $variant);

        if ($locale === $group->locale) {
            return $source;
        }

        $existing = $this->readTranslates->findByGroup(groupId: $group->id, key: $key, locale: $locale);

        if ($existing !== null) {
            return $existing;
        }

        $translated = $this->variantTranslator->translate($variant, $group->locale, $locale, $group->context);

        return $this->link($group, $key, $translated, $locale, $source);
    }

    /**
     * Stores a ready translation of a slot instead of the current one.
     */
    public function replace(Group $group, string $slot, Types $translated, string $locale, Types $sourceVariant): Translate
    {
        $source = $this->source($group, SlotKey::base($slot), $sourceVariant);
        $this->links->deleteByGroupId($group->id, $slot, $locale);

        return $this->link($group, $slot, $translated, $locale, $source);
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
