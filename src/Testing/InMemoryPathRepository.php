<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

use function array_slice;
use function in_array;

use const PHP_INT_MAX;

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

    public function listByParentIds(array $parentIds): array
    {
        $ids = array_map(static fn (PathId $id): string => $id->value, $parentIds);

        return array_values(array_filter(
            $this->store->paths,
            static fn (Path $path): bool => $path->parentId !== null && in_array($path->parentId->value, $ids, true),
        ));
    }

    public function find(PathId $id): Path|null
    {
        return $this->store->paths[$id->value] ?? null;
    }

    public function createMany(array $paths): array
    {
        return array_map(function (NewPath $new): Path {
            foreach ($new->parentId === null ? $this->listRoot(0, PHP_INT_MAX) : $this->listByParentIds([$new->parentId]) as $path) {
                if ($path->value === $new->value) {
                    return $path;
                }
            }

            $path = new Path(new PathId($this->store->nextId()), $new->value, $new->parentId, $new->groupId, $new->note);

            return $this->store->paths[$path->id->value] = $path;
        }, $paths);
    }

    public function deleteMany(array $ids): void
    {
        foreach ($ids as $id) {
            unset($this->store->paths[$id->value]);
        }
    }
}
