<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Translate as TranslateView;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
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
use EugeneErg\IcuI18nTranslator\Translation\StoredText;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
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
    private const PAGE = 500;

    public function __construct(
        private ReadGroupRepositoryInterface $readGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private WriteTranslateRepositoryInterface $writeTranslates,
        private WriteGroupTranslateRepositoryInterface $links,
        private TranslationMemory $memory,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
    ) {
    }

    /**
     * @return list<Group>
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
        $translates = $this->memory->open([$group], [$locale])->of($group, $locale);
        $machine = static fn (string $key): bool|null => isset($translates[$key])
            ? $translates[$key]->machine && $locale !== $group->locale
            : null;
        $types = $this->icu->parse($group->originalPattern);
        $variants = $types->getAllVariants();
        $result = [];

        foreach ($variants as $key => $variant) {
            $result[(string) $key] = new TranslateView(
                cases: $variant->cases,
                pattern: $translates[$key]->pattern ?? null,
                machine: $machine((string) $key),
            );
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
                machine: $machine($slot),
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

        $types = $this->icu->withPluralNumbers($cases->types[array_key_first($cases->types)], $message);
        $stored = $this->memory->open([$group], [$locale]);
        $stored->put($group, $key, (string) $types, $locale);
        $stored->flush();

        return $stored->of($group, $locale)[$key]->link->translate ?? throw new IncorrectTransferPatternException();
    }

    public function deleteTranslateFromGroup(GroupId $groupId, string $key, string $locale): void
    {
        $this->links->deleteMany(array_values(array_filter(
            $this->readTranslates->links([$groupId], [$locale]),
            static fn (GroupTranslate $link): bool => $link->key === $key,
        )));
    }

    /**
     * The machine translations into $locale (of one group or of all, of one slot or of every) become a person's.
     *
     * @return int number of approved translations
     */
    public function approveMachineTranslations(GroupId|null $groupId, string $locale, string|null $key = null): int
    {
        $approved = 0;

        foreach ($this->machineLinks($groupId, $locale, $key) as $links) {
            // the same translates, linked without a source: a person's from now on
            $this->links->deleteMany($links);
            $this->links->createMany(array_map(
                static fn (GroupTranslate $link): GroupTranslate => new GroupTranslate($link->groupId, $link->key, $link->translate),
                $links,
            ));
            $approved += count($links);
        }

        return $approved;
    }

    /**
     * Removes machine translations into $locale (of one group or of all), keeping the ones
     * written or imported by people and the messages themselves. The removed ones are
     * translated again on the next request — for example by a better provider.
     *
     * @return int number of removed translations
     */
    public function deleteMachineTranslations(GroupId|null $groupId, string $locale): int
    {
        $removed = 0;

        foreach ($this->machineLinks($groupId, $locale, null) as $links) {
            $this->links->deleteMany($links);
            $removed += count($links);
        }

        return $removed;
    }

    public function deleteTranslate(TranslateId $translateId): void
    {
        $this->writeTranslates->delete($translateId);
    }

    /**
     * Links to machine translations into $locale, a page of groups at a time.
     *
     * @return iterable<non-empty-list<GroupTranslate>>
     *
     * @throws GroupNotFoundException
     */
    private function machineLinks(GroupId|null $groupId, string $locale, string|null $key): iterable
    {
        foreach ($groupId === null ? $this->pages() : [[$this->group($groupId)]] as $groups) {
            $ids = array_map(
                static fn (Group $group): GroupId => $group->id,
                array_values(array_filter($groups, static fn (Group $group): bool => $group->locale !== $locale)),
            );
            $links = array_values(array_filter(
                $ids === [] ? [] : $this->readTranslates->links($ids, [$locale]),
                static fn (GroupTranslate $link): bool => $link->sourceId !== null && ($key === null || $link->key === $key),
            ));

            if ($links !== []) {
                yield $links;
            }
        }
    }

    /**
     * @return iterable<list<Group>>
     */
    private function pages(): iterable
    {
        $offset = 0;

        do {
            $page = $this->readGroups->list($offset, self::PAGE);

            yield $page;
            $offset += self::PAGE;
        } while (count($page) === self::PAGE);
    }

    /**
     * @throws GroupNotFoundException
     */
    private function group(GroupId $groupId): Group
    {
        return $this->readGroups->findMany([$groupId])[0] ?? throw new GroupNotFoundException();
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
     * @param array<array-key, StoredText> $translates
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
