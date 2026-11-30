<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Translate as TranslateView;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnknownTranslateKeyException;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function array_slice;
use function count;
use function in_array;

/**
 * Browsing and manual editing of stored messages and their translations.
 *
 * @internal
 */
final readonly class CatalogService
{
    public function __construct(
        private ReadGroupRepositoryInterface $readGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private WriteTranslateRepositoryInterface $writeTranslates,
        private WriteGroupTranslateRepositoryInterface $links,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
    ) {
    }

    /**
     * @return Group[]
     *
     * @throws InvalidPaginationException
     */
    public function getGroups(int $pageSize, int $page): array
    {
        if ($pageSize < 1 || $page < 1) {
            throw new InvalidPaginationException($pageSize, $page);
        }

        return $this->readGroups->list(($page - 1) * $pageSize, $pageSize);
    }

    /**
     * @return array<array-key, TranslateView> slot key => translate (numeric keys become int)
     *
     * @throws TranslatorExceptionInterface
     */
    public function getTranslates(GroupId $groupId, string $locale): array
    {
        $group = $this->group($groupId);
        $translates = $this->readTranslates->groupListByKey($groupId, $locale);
        $types = $this->icu->parse($group->originalPattern);
        $variants = $types->getAllVariants();
        $result = [];

        foreach ($variants as $key => $variant) {
            $result[(string) $key] = new TranslateView(cases: $variant->cases, pattern: $translates[$key]->pattern ?? null);
        }

        // slots for plural forms of the language that the message does not have
        foreach ($this->slotKeys($types, $locale) as $slot) {
            if (!SlotKey::isDerived($slot)) {
                continue;
            }

            $cases = $variants[(int) SlotKey::base($slot)]->cases ?? [];

            foreach (SlotKey::parts($slot) as [$type, $variable, $category]) {
                $cases[$type][$variable] = $category;
            }

            $result[$slot] = new TranslateView(
                cases: $cases,
                pattern: $translates[$slot]->pattern ?? null,
                inheritedFrom: $this->inheritedFrom($slot, $translates),
                needsReview: !isset($translates[$slot]),
            );
        }

        return $result;
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function setTranslate(GroupId $groupId, string $key, string $locale, string $pattern): Translate
    {
        $group = $this->group($groupId);
        $message = $this->icu->parse($group->originalPattern);

        if (!in_array($key, $this->slotKeys($message, $locale), true)) {
            throw new UnknownTranslateKeyException($key, $locale);
        }

        $cases = $this->icu->cases($this->icu->parse($pattern));

        if (count($cases->types) !== 1) {
            throw new IncorrectTransferPatternException();
        }

        $pattern = (string) $this->icu->withPluralNumbers($cases->types[array_key_first($cases->types)], $message);
        $translate = $this->readTranslates->find($pattern, $locale) ?? $this->writeTranslates->create($pattern, $locale);
        $this->links->deleteByGroupId($groupId, $key, $locale);
        $this->links->create($groupId, $translate->id, $key);

        return $translate;
    }

    public function deleteTranslateFromGroup(GroupId $groupId, string $key, string $locale): void
    {
        $this->links->deleteByGroupId($groupId, $key, $locale);
    }

    public function deleteTranslate(TranslateId $translateId): void
    {
        $this->writeTranslates->delete($translateId);
    }

    /**
     * @throws GroupNotFoundException
     */
    private function group(GroupId $groupId): Group
    {
        return $this->readGroups->find($groupId) ?? throw new GroupNotFoundException();
    }

    /**
     * All slot keys of a message for a language: its variants plus derived plural forms.
     *
     * @return list<string>
     */
    private function slotKeys(Types $types, string $locale): array
    {
        return $this->localeVariator->keys($this->localeVariator->forLocale($this->icu->cases($types)->variator, $locale));
    }

    /**
     * @param array<array-key, Translate> $translates
     */
    private function inheritedFrom(string $slot, array $translates): string
    {
        foreach (array_slice(SlotKey::fallbacks($slot), 1) as $fallback) {
            // a derived slot is usable only when filled; the variant always is (it is translated on demand)
            if (isset($translates[$fallback])) {
                return $fallback;
            }
        }

        return SlotKey::base($slot);
    }
}
