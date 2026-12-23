<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

use function array_values;
use function count;

/**
 * Which text each slot of a message has. A slot has one text in a language: whatever changes it locks the message,
 * reads what is stored now, and stores the change whole or not at all.
 *
 * Storages written to before that was so can hold several texts of a slot. A person's is the one then, and the next
 * change of the slot leaves one.
 *
 * @internal
 */
final readonly class Links
{
    public function __construct(
        private ReadTranslateRepositoryInterface $read,
        private WriteGroupTranslateRepositoryInterface $write,
        private TransactionInterface $transaction,
    ) {
    }

    /**
     * The text of a slot among those stored for it.
     *
     * @param non-empty-list<GroupTranslate> $links
     */
    public static function current(array $links): GroupTranslate
    {
        $result = null;

        foreach ($links as $link) {
            if ($result === null || $link->sourceId === null || $result->sourceId !== null) {
                $result = $link;
            }
        }

        return $result;
    }

    private static function slot(GroupTranslate $link): string
    {
        return $link->groupId->value . "\0" . $link->translate->locale . "\0" . $link->key;
    }

    /**
     * A link as the storage tells it from others, and who made its text.
     */
    private static function id(GroupTranslate $link): string
    {
        return $link->translate->id->value . "\0" . $link->sourceId?->value;
    }

    /**
     * @param list<GroupTranslate> $stored
     * @param list<GroupTranslate> $read
     */
    private static function changed(array $stored, array $read): bool
    {
        return array_diff(array_map(self::id(...), $stored), array_map(self::id(...), $read)) !== [];
    }

    /**
     * @param list<GroupId> $groups
     * @param list<string> $locales
     *
     * @return array<string, non-empty-list<GroupTranslate>> the links of each slot
     */
    public function read(array $groups, array $locales): array
    {
        $result = [];

        foreach ($groups === [] || $locales === [] ? [] : $this->read->links($groups, $locales) as $link) {
            $result[self::slot($link)][] = $link;
        }

        return $result;
    }

    /**
     * @param non-empty-list<NewLink> $new one for a slot
     *
     * @return non-empty-list<GroupTranslate> what the slots have now, in the same order
     */
    public function store(array $new): array
    {
        $groups = [];
        $locales = [];

        foreach ($new as $item) {
            $groups[$item->link->groupId->value] = $item->link->groupId;
            $locales[$item->link->translate->locale] = $item->link->translate->locale;
        }

        $groups = array_values($groups);
        $locales = array_values($locales);

        return $this->transaction->run($groups, function () use ($new, $groups, $locales): array {
            $current = $this->read($groups, $locales);
            $delete = [];
            $create = [];
            $result = [];

            foreach ($new as $item) {
                $stored = $current[self::slot($item->link)] ?? [];

                if ($item->yields && $stored !== [] && self::changed($stored, $item->replaced)) {
                    $result[] = self::current($stored);

                    continue;
                }

                $delete[] = $stored;
                $create[] = $item->link;
                $result[] = $item->link;
            }

            $this->write(array_merge([], ...$delete), $create);

            return $result;
        });
    }

    /**
     * The machine's texts become a person's.
     *
     * @param list<GroupId> $groups
     * @param string|null $key of one slot, of all when null
     *
     * @return int how many
     */
    public function approve(array $groups, string $locale, string|null $key): int
    {
        return $this->transaction->run($groups, function () use ($groups, $locale, $key): int {
            $delete = [];
            $create = [];

            foreach ($this->read($groups, [$locale]) as $links) {
                $link = self::current($links);

                if ($link->sourceId !== null && ($key === null || $link->key === $key)) {
                    $delete[] = $links;
                    $create[] = new GroupTranslate($link->groupId, $link->key, $link->translate);
                }
            }

            $this->write(array_merge([], ...$delete), $create);

            return count($create);
        });
    }

    /**
     * Removes the machine's texts.
     *
     * @param list<GroupId> $groups
     *
     * @return int how many
     */
    public function removeMachine(array $groups, string $locale): int
    {
        return $this->transaction->run($groups, function () use ($groups, $locale): int {
            $delete = [];

            foreach ($this->read($groups, [$locale]) as $links) {
                if (self::current($links)->sourceId !== null) {
                    $delete[] = $links;
                }
            }

            $this->write(array_merge([], ...$delete), []);

            return count($delete);
        });
    }

    public function remove(GroupId $group, string $locale, string $key): void
    {
        $this->transaction->run([$group], function () use ($group, $locale, $key): void {
            $links = $this->read([$group], [$locale])[$group->value . "\0" . $locale . "\0" . $key] ?? [];
            $this->write($links, []);
        });
    }

    /**
     * @param list<GroupTranslate> $delete
     * @param list<GroupTranslate> $create
     */
    private function write(array $delete, array $create): void
    {
        if ($delete !== []) {
            $this->write->deleteMany($delete);
        }

        if ($create !== []) {
            $this->write->createMany($create);
        }
    }
}
