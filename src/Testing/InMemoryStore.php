<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;

/**
 * Shared state of the in-memory repositories used by integration tests.
 */
final class InMemoryStore
{
    /**
     * @var array<string, Group>
     */
    public array $groups = [];

    /**
     * @var array<string, Translate>
     */
    public array $translates = [];

    /**
     * @var list<GroupTranslate>
     */
    public array $groupTranslates = [];

    /**
     * @var array<string, Path>
     */
    public array $paths = [];

    private int $sequence = 0;

    public function nextId(): string
    {
        return (string) ++$this->sequence;
    }
}
