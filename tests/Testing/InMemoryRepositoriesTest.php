<?php

declare(strict_types=1);

namespace Tests\Testing;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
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
        [$first, $menu, $german] = $groups->createMany([
            new NewGroup('Hello', 'Hello', 'en'),
            new NewGroup('Hello', 'Hello', 'en', 'menu'),
            new NewGroup('Hello', 'Hello', 'de'),
        ]);

        $this->assertSame([$first, $menu], $groups->findByKeys([new GroupKey('Hello'), new GroupKey('Hello', 'menu'), new GroupKey('Bye')], 'en'));
        $this->assertSame([$first, $german], $groups->findByKeys([new GroupKey('Hello')]));
        $this->assertSame([$menu], $groups->list(1, 1));

        $groups->delete($first->id);
        $this->assertSame([$german], $groups->findMany([$first->id, $german->id]));
    }

    #[Test]
    public function pathsAreListedByParentsAndDeleted(): void
    {
        $paths = new InMemoryPathRepository(new InMemoryStore());
        [$first, $second] = $paths->createMany([new NewPath('a'), new NewPath('b')]);
        [$child, $other] = $paths->createMany([new NewPath('c', $first->id), new NewPath('d', $second->id, note: 'why')]);

        $this->assertSame([$second], $paths->listRoot(1, 10));
        $this->assertSame($second, $paths->findRoot('b'));
        $this->assertSame([$child, $other], $paths->listByParentIds([$first->id, $second->id]));
        $this->assertSame($other, $paths->find($other->id));

        $paths->deleteMany([$other->id, $second->id]);
        $this->assertNull($paths->find($other->id));
        $this->assertNull($paths->findRoot('b'));
    }

    #[Test]
    public function translationsAreLinkedAndUnlinkedOnDelete(): void
    {
        $store = new InMemoryStore();
        [$group] = (new InMemoryGroupRepository($store))->createMany([new NewGroup('Hello', 'Hello', 'en')]);
        $translates = new InMemoryTranslateRepository($store);
        $links = new InMemoryGroupTranslateRepository($store);
        [$manual, $machine] = $translates->createMany(['Привет', 'Здравствуй'], 'ru');
        $first = new GroupTranslate($group->id, '0', $manual);
        $second = new GroupTranslate($group->id, '1', $machine, $manual->id);
        $links->createMany([$first, $second]);

        $this->assertSame([$first, $second], $translates->links([$group->id], ['ru', 'de']));
        $this->assertSame([], $translates->links([$group->id], ['de']));
        $this->assertSame([$second], $translates->linksTo([$machine->id]));
        $this->assertSame([$manual], $translates->findMany(['Привет', 'Пока'], 'ru'));
        $this->assertSame($machine, $translates->findByPattern('Здравствуй'));

        $translates->delete($manual->id);
        $this->assertEquals([new GroupTranslate($group->id, '1', $machine)], $store->groupTranslates);

        $links->deleteMany($store->groupTranslates);
        $this->assertSame([], $store->groupTranslates);
    }
}
