<?php

declare(strict_types=1);

namespace Tests\Testing;

use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTransaction;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\Storage;
use EugeneErg\IcuI18nTranslator\Testing\StoragePromises;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class InMemoryStorageTest extends TestCase
{
    use StoragePromises;

    protected function storage(): Storage
    {
        $store = new InMemoryStore();
        $groups = new InMemoryGroupRepository($store);
        $translates = new InMemoryTranslateRepository($store);
        $paths = new InMemoryPathRepository($store);

        return new Storage($groups, $groups, $translates, $translates, new InMemoryGroupTranslateRepository($store), $paths, $paths, new InMemoryTransaction($store));
    }
}
