<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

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

    public function findByPattern(string $originalPattern, string|null $context, string|null $locale = null): Group|null
    {
        foreach ($this->store->groups as $group) {
            if ($group->originalPattern === $originalPattern && $group->context === $context && ($locale === null || $group->locale === $locale)) {
                return $group;
            }
        }

        return null;
    }

    public function find(GroupId $id): Group|null
    {
        return $this->store->groups[$id->value] ?? null;
    }

    public function list(int $offset, int $limit): array
    {
        return array_slice(array_values($this->store->groups), $offset, $limit);
    }

    public function create(string $originalPattern, string $pattern, string|null $context, string $locale): Group
    {
        $group = new Group(new GroupId($this->store->nextId()), $originalPattern, $pattern, $locale, $context);

        return $this->store->groups[$group->id->value] = $group;
    }

    public function delete(GroupId $id): void
    {
        unset($this->store->groups[$id->value]);
    }
}
