<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use Closure;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

/**
 * Changes of the storage that belong together: the old translations go only when the new ones are in.
 *
 * The library calls it around the shortest pieces of work it can, never while a provider is asked. Without an
 * implementation of it a process that stops between two writes loses what the first of them removed.
 */
interface TransactionInterface
{
    /**
     * Runs $work: all it writes is stored, or nothing when it throws, and the exception goes on.
     *
     * Before $work starts, the rows of $locked are locked for writing (SELECT … FOR UPDATE): work on the same message
     * or file in another process waits until this one is stored, and then reads it. $work reads what it changes, so
     * its reads go to the database it writes to, not to a replica.
     *
     * $work may be run again after a deadlock; what it returns is of the last time.
     *
     * @template TResult
     *
     * @param list<GroupId|PathId> $locked messages and files; the ones that do not exist are passed over
     * @param Closure(): TResult $work
     *
     * @return TResult
     */
    public function run(array $locked, Closure $work): mixed;
}
