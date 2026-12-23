<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Services\FileNode;
use EugeneErg\IcuI18nTranslator\Services\FileTree;
use EugeneErg\IcuI18nTranslator\Services\StoredNode;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

/**
 * What every storage of the translator promises, as tests of PHPUnit: use the trait in a test case of yours and return
 * your repositories from storage().
 *
 *     final class MyStorageTest extends TestCase
 *     {
 *         use StoragePromises;
 *
 *         protected function storage(): Storage
 *         {
 *             return new Storage(…); // empty
 *         }
 *     }
 *
 * @phpstan-require-extends \PHPUnit\Framework\TestCase
 */
trait StoragePromises
{
    /**
     * The storage of one test, empty.
     */
    abstract protected function storage(): Storage;

    #[Test]
    public function aMessageIsStoredOnce(): void
    {
        $storage = $this->storage();
        $first = $storage->writeGroups->createMany([new NewGroup('Open', '{0}', 'en', 'menu')])[0];
        $second = $storage->writeGroups->createMany([new NewGroup('Open', '{0}', 'en', 'menu'), new NewGroup('Open', '{0}', 'en')]);

        self::assertEquals($first, $second[0]);
        self::assertNotEquals($first->id, $second[1]->id);
        self::assertCount(2, $storage->readGroups->list(0, 10));
    }

    #[Test]
    public function aTextIsStoredOnce(): void
    {
        $storage = $this->storage();
        $first = $storage->writeTranslates->createMany(['Открыть'], 'ru')[0];
        $second = $storage->writeTranslates->createMany(['Открыть', 'Закрыть'], 'ru');

        self::assertEquals($first, $second[0]);
        self::assertCount(2, $storage->readTranslates->findMany(['Открыть', 'Закрыть'], 'ru'));
    }

    #[Test]
    public function aKeyIsStoredOnceAndStaysAsItIs(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $root = $storage->writePaths->createMany([new NewPath('messages')])[0];
        $first = $storage->writePaths->createMany([new NewPath('open', $root->id, $group->id, 'a note')])[0];

        self::assertEquals($first, $storage->writePaths->createMany([new NewPath('open', $root->id)])[0]);
        self::assertEquals([$first], $storage->readPaths->listByParentIds([$root->id]));
    }

    #[Test]
    public function aFileIsStoredOnce(): void
    {
        $storage = $this->storage();
        $translator = $storage->translator();

        self::assertEquals($translator->createEmptyFile('messages'), $translator->createEmptyFile('messages'));
        self::assertEquals($storage->readPaths->findRoot('messages'), $storage->writePaths->createMany([new NewPath('messages')])[0]);
        self::assertCount(1, $translator->getFiles(10));
    }

    #[Test]
    public function theLinksOfADeletedTextGoAndThoseThatItIsTheSourceOfStay(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        [$source] = $storage->writeTranslates->createMany(['Open'], 'en');
        [$text] = $storage->writeTranslates->createMany(['Открыть'], 'ru');
        $storage->links->createMany([new GroupTranslate($group->id, '0', $source), new GroupTranslate($group->id, '0', $text, $source->id)]);
        $storage->writeTranslates->delete($source->id);

        self::assertEquals([new GroupTranslate($group->id, '0', $text)], $storage->readTranslates->links([$group->id], ['en', 'ru']));
    }

    #[Test]
    public function theLinksOfADeletedMessageGoAndItsKeyStaysEmpty(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $storage->translator()->setTranslate($group->id, '0', 'ru', 'Открыть');
        $root = $storage->writePaths->createMany([new NewPath('messages')])[0];
        $key = $storage->writePaths->createMany([new NewPath('open', $root->id, $group->id, 'a note')])[0];
        $storage->writeGroups->delete($group->id);

        self::assertSame([], $storage->readTranslates->links([$group->id], ['ru']));
        self::assertEquals(new Path($key->id, 'open', $root->id, null, 'a note'), $storage->readPaths->find($key->id));
    }

    #[Test]
    public function aTransactionStoresAllOrNothing(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $root = $storage->writePaths->createMany([new NewPath('messages')])[0];
        $create = static fn (): Path => $storage->writePaths->createMany([new NewPath('open', $root->id, $group->id)])[0];

        $this->stops(static fn () => $storage->transaction->run([$group->id, $root->id], static function () use ($create): never {
            $create();

            throw new RuntimeException('The process stops.');
        }));
        self::assertSame([], $storage->readPaths->listByParentIds([$root->id]));

        self::assertEquals([$storage->transaction->run([$group->id, $root->id], $create)], $storage->readPaths->listByParentIds([$root->id]));
    }

    #[Test]
    public function aTranslationStaysWhenTheProcessStopsWhileReplacingIt(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $storage->translator()->setTranslate($group->id, '0', 'ru', 'Открыть');
        $stopping = $storage->translator(links: $this->stoppingLinks($storage));

        $this->stops(static fn () => $stopping->setTranslate($group->id, '0', 'ru', 'Раскрыть'));
        self::assertSame(['Открыть', false], $this->text($storage, $group));
    }

    #[Test]
    public function aMachinesTranslationStaysWhenTheProcessStopsWhileApprovingIt(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $storage->translator($this->provider('Открыть'))->translateMessage('Open', [], 'ru', 'en');
        $stopping = $storage->translator(links: $this->stoppingLinks($storage));

        $this->stops(static fn () => $stopping->approveMachineTranslations($group->id, 'ru'));
        self::assertSame(['Открыть', true], $this->text($storage, $group));

        self::assertSame(1, $storage->translator()->approveMachineTranslations($group->id, 'ru'));
        self::assertSame(['Открыть', false], $this->text($storage, $group));
    }

    #[Test]
    public function aFileStaysWhenTheProcessStopsWhileReplacingIt(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $keys = static fn (string ...$keys): Closure => static fn (): array => array_values(array_map(static fn (string $key): FileNode => new FileNode($key, groupId: $group->id), $keys));
        $stored = (new FileTree($storage->readPaths, $storage->writePaths, $storage->readGroups, $storage->transaction))->save('messages', $keys('a', 'b'));
        $paths = self::createStub(WritePathRepositoryInterface::class);
        $paths->method('deleteMany')->willReturnCallback($storage->writePaths->deleteMany(...));
        $paths->method('createMany')->willThrowException(new RuntimeException('The process stops.'));
        $stopping = new FileTree($storage->readPaths, $paths, $storage->readGroups, $storage->transaction);

        $this->stops(static fn (): StoredNode => $stopping->save('messages', $keys('a', 'b', 'c')));
        self::assertEquals($stored, $stopping->file('messages'));
    }

    #[Test]
    public function thePersonsTextStaysThatWasWrittenWhileAMachineTranslated(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $provider = $this->provider('Открыть', static fn () => $storage->translator()->setTranslate($group->id, '0', 'ru', 'Раскрыть'));

        self::assertSame('Раскрыть', $storage->translator($provider)->translateMessage('Open', [], 'ru', 'en'));
        self::assertSame(['Раскрыть', false], $this->text($storage, $group));
    }

    #[Test]
    public function twoMachinesAtOnceLeaveOneText(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        $second = $storage->translator($this->provider('Раскрыть'));
        $first = $storage->translator($this->provider('Открыть', static fn (): string => $second->translateMessage('Open', [], 'ru', 'en')));

        self::assertSame('Раскрыть', $first->translateMessage('Open', [], 'ru', 'en'));
        self::assertCount(1, $storage->readTranslates->links([$group->id], ['ru']));
    }

    /**
     * Such as versions before the promises could leave.
     */
    #[Test]
    public function ofSeveralTextsOfOneSlotThePersonsIsTheOneAndAChangeLeavesOne(): void
    {
        $storage = $this->storage();
        $group = $this->message($storage);
        [$source] = $storage->writeTranslates->createMany(['Open'], 'en');
        [$person, $machine] = $storage->writeTranslates->createMany(['Открыть', 'Раскрыть'], 'ru');
        $storage->links->createMany([
            new GroupTranslate($group->id, '0', $person),
            new GroupTranslate($group->id, '0', $machine, $source->id),
        ]);
        self::assertSame(['Открыть', false], $this->text($storage, $group));
        self::assertSame(0, $storage->translator()->deleteMachineTranslations($group->id, 'ru'));

        $storage->translator()->setTranslate($group->id, '0', 'ru', 'Отворить');
        self::assertSame(['Отворить', false], $this->text($storage, $group));
        self::assertCount(1, $storage->readTranslates->links([$group->id], ['ru']));

        $storage->translator()->deleteTranslateFromGroup($group->id, '0', 'ru');
        self::assertSame([], $storage->readTranslates->links([$group->id], ['ru']));
    }

    private function message(Storage $storage): Group
    {
        return $storage->writeGroups->createMany([new NewGroup('Open', '{0}', 'en')])[0];
    }

    /**
     * @return array{string|null, bool|null} the translation into Russian and whether a machine made it
     */
    private function text(Storage $storage, Group $group): array
    {
        $text = $storage->translator()->getTranslates($group->id, 'ru')['0'];

        return [$text->pattern, $text->machine];
    }

    /**
     * @param Closure(): mixed $work
     */
    private function stops(Closure $work): void
    {
        $message = null;

        try {
            $work();
        } catch (RuntimeException $exception) {
            $message = $exception->getMessage();
        }

        self::assertSame('The process stops.', $message);
    }

    private function stoppingLinks(Storage $storage): WriteGroupTranslateRepositoryInterface
    {
        $links = self::createStub(WriteGroupTranslateRepositoryInterface::class);
        $links->method('deleteMany')->willReturnCallback($storage->links->deleteMany(...));
        $links->method('createMany')->willThrowException(new RuntimeException('The process stops.'));

        return $links;
    }

    /**
     * @param (Closure(): mixed)|null $meanwhile what another process does while the provider answers
     */
    private function provider(string $answer, Closure|null $meanwhile = null): TranslatorInterface
    {
        $provider = self::createStub(TranslatorInterface::class);
        $provider->method('canTranslate')->willReturn(true);
        $provider->method('translate')->willReturnCallback(static function (TranslationRequest $request) use ($answer, $meanwhile): TranslationResult {
            if ($meanwhile !== null) {
                $meanwhile();
            }

            return new TranslationResult(array_map(static fn (SourceText $text): Translated => new Translated([$answer]), $request->texts));
        });

        return $provider;
    }
}
