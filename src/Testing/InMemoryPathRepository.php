<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

use function array_slice;

final readonly class InMemoryPathRepository implements ReadPathRepositoryInterface, WritePathRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function findRoot(string $value): Path|null
    {
        foreach ($this->store->paths as $path) {
            if ($path->parentId === null && $path->value === $value) {
                return $path;
            }
        }

        return null;
    }

    public function listRoot(int $offset, int $limit): array
    {
        return array_slice(array_values(array_filter($this->store->paths, static fn (Path $path): bool => $path->parentId === null)), $offset, $limit);
    }

    public function listByParentId(PathId $parentId): array
    {
        return array_values(array_filter($this->store->paths, static fn (Path $path): bool => $path->parentId?->value === $parentId->value));
    }

    public function findChild(string $value, PathId $parentId): Path|null
    {
        foreach ($this->listByParentId($parentId) as $path) {
            if ($path->value === $value) {
                return $path;
            }
        }

        return null;
    }

    public function findById(PathId $id): Path|null
    {
        return $this->store->paths[$id->value] ?? null;
    }

    public function create(string $value, PathId|null $parentId = null, GroupId|null $groupId = null, string|null $note = null): Path
    {
        $path = new Path(new PathId($this->store->nextId()), $value, $parentId, $groupId, $note);

        return $this->store->paths[$path->id->value] = $path;
    }

    public function delete(PathId $id): void
    {
        unset($this->store->paths[$id->value]);
    }
}
