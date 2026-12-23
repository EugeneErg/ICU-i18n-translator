<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use Closure;

/**
 * For a storage that has no transactions: the work is just run.
 */
final readonly class NoTransaction implements TransactionInterface
{
    public function run(array $locked, Closure $work): mixed
    {
        return $work();
    }
}
