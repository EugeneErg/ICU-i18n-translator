<?php

declare(strict_types=1);

namespace Tests\Testing;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The in-memory repositories are part of the package: other packages test against them.
 *
 * @internal
 */
final class InMemoryRepositoriesTest extends TestCase
{
    #[Test]
    public function groupsAreFoundAndDeleted(): void
    {
        $groups = new InMemoryGroupRepository(new InMemoryStore());
        $group = $groups->create('Hello', 'Hello', null, 'en');

        $this->assertSame($group, $groups->find($group->id));
        $groups->delete($group->id);
        $this->assertNull($groups->find($group->id));
    }

    #[Test]
    public function pathsAreListedByRootAndFoundById(): void
    {
        $paths = new InMemoryPathRepository(new InMemoryStore());
        $first = $paths->create('a');
        $second = $paths->create('b');
        $paths->create('c', $first->id);

        $this->assertSame([$second], $paths->listRoot(1, 10));
        $this->assertSame($first, $paths->findById($first->id));
    }

    #[Test]
    public function translationsAreListedByKeysAndUnlinkedOnDelete(): void
    {
        $store = new InMemoryStore();
        $group = (new InMemoryGroupRepository($store))->create('Hello', 'Hello', null, 'en');
        $translates = new InMemoryTranslateRepository($store);
        $links = new InMemoryGroupTranslateRepository($store);
        $manual = $translates->create('Привет', 'ru');
        $machine = $translates->create('Здравствуй', 'ru');
        $links->create($group->id, $manual->id, '0', null);
        $links->create($group->id, $machine->id, '1', $manual->id);

        $this->assertSame([$manual], array_values($translates->keysListByKey($group->id, 'ru', ['0'])));

        $translates->delete($manual->id);

        $this->assertEquals([new GroupTranslate($group->id, $machine->id, '1', null)], $store->groupTranslates);
    }
}
