<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

use function array_slice;

final readonly class InMemoryGroupRepository implements ReadGroupRepositoryInterface, WriteGroupRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function findMany(array $ids): array
    {
        return array_values(array_filter(array_map(fn (GroupId $id): Group|null => $this->store->groups[$id->value] ?? null, $ids)));
    }

    public function findByKeys(array $keys, string|null $locale = null): array
    {
        return array_values(array_filter(
            $this->store->groups,
            static fn (Group $group): bool => ($locale === null || $group->locale === $locale) && array_filter(
                $keys,
                static fn (GroupKey $key): bool => $key->originalPattern === $group->originalPattern && $key->context === $group->context,
            ) !== [],
        ));
    }

    public function list(int $offset, int $limit): array
    {
        return array_slice(array_values($this->store->groups), $offset, $limit);
    }

    public function createMany(array $groups): array
    {
        return array_map(function (NewGroup $new): Group {
            $group = new Group(new GroupId($this->store->nextId()), $new->originalPattern, $new->pattern, $new->locale, $new->context);

            return $this->store->groups[$group->id->value] = $group;
        }, $groups);
    }

    public function delete(GroupId $id): void
    {
        unset($this->store->groups[$id->value]);
    }
}
