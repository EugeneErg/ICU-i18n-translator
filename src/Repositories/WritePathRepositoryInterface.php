<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

interface WritePathRepositoryInterface
{
    /**
     * @param list<NewPath> $paths
     *
     * @return list<Path> in the same order
     */
    public function createMany(array $paths): array;

    /**
     * @param list<PathId> $ids children before their parents
     */
    public function deleteMany(array $ids): void;
}
