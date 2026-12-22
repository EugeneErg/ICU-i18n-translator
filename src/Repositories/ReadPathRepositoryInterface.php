<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

interface ReadPathRepositoryInterface
{
    public function findRoot(string $value): Path|null;

    /**
     * @return list<Path>
     */
    public function listRoot(int $offset, int $limit): array;

    /**
     * The children of the paths, those of one parent in the order they were created: it is the order of the file.
     *
     * @param list<PathId> $parentIds any number of them: split a query too long for the storage
     *
     * @return list<Path>
     */
    public function listByParentIds(array $parentIds): array;

    public function find(PathId $id): Path|null;
}
