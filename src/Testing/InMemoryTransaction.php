<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use Closure;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use Throwable;

/**
 * There is one process, so nothing is locked.
 */
final readonly class InMemoryTransaction implements TransactionInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function run(array $locked, Closure $work): mixed
    {
        $before = clone $this->store;

        try {
            return $work();
        } catch (Throwable $exception) {
            $this->store->groups = $before->groups;
            $this->store->translates = $before->translates;
            $this->store->groupTranslates = $before->groupTranslates;
            $this->store->paths = $before->paths;

            throw $exception;
        }
    }
}
