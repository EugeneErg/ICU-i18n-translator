<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\TranslatorFactory;

use function count;

use const JSON_UNESCAPED_UNICODE;

/**
 * Uploading a file makes the stored file equal to it.
 *
 * @internal
 */
final class FileSyncTest extends TestCase
{
    private const DICTIONARY = ['Hello' => 'Привет', 'Bye' => 'Пока', 'Hi' => 'Хай'];

    #[Test]
    public function changedMessageIsUpdated(): void
    {
        $translator = (new TranslatorFactory(self::DICTIONARY))->translator;
        $translator->addFile('json', 'm', $this->json(['greet' => 'Hello']), 'en');
        $this->assertSame($this->json(['greet' => 'Привет']), $translator->getFile('json', 'm', 'ru'));

        $translator->addFile('json', 'm', $this->json(['greet' => 'Bye']), 'en');

        $this->assertSame($this->json(['greet' => 'Bye']), $translator->getFile('json', 'm', 'en'));
        $this->assertSame($this->json(['greet' => 'Пока']), $translator->getFile('json', 'm', 'ru'));
    }

    /**
     * "a.b" and "b" under "a" are written the same way with dots, and are two messages.
     */
    #[Test]
    public function keyWithADotIsNotANestedOne(): void
    {
        $translator = (new TranslatorFactory(self::DICTIONARY))->translator;
        $source = $this->json(['a.b' => 'Hello', 'a' => ['b' => 'Bye']]);

        $this->assertSame(['a.b', 'a.b'], $translator->addFile('json', 'm', $source, 'en')->imported);
        $this->assertSame($source, $translator->getFile('json', 'm', 'en'));
        $this->assertSame($this->json(['a.b' => 'Привет', 'a' => ['b' => 'Пока']]), $translator->getFile('json', 'm', 'ru'));

        $result = $translator->importTranslations('json', 'm', $this->json(['a.b' => 'Здравствуйте', 'a' => ['b' => 'До {day}']]), 'ru');

        $this->assertSame(['a.b'], $result->imported);
        $this->assertSame(['a.b' => 'unknown arguments: day'], $result->skipped);
        $this->assertSame($this->json(['a.b' => 'Здравствуйте', 'a' => ['b' => 'Пока']]), $translator->getFile('json', 'm', 'ru'));
    }

    #[Test]
    public function removedKeysDisappear(): void
    {
        $translator = (new TranslatorFactory(self::DICTIONARY))->translator;
        $translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye', 'c' => ['d' => 'Hi']]), 'en');

        $translator->addFile('json', 'm', $this->json(['a' => 'Hello']), 'en');

        $this->assertSame($this->json(['a' => 'Hello']), $translator->getFile('json', 'm', 'en'));
    }

    #[Test]
    public function messageBecomesABranchAndBack(): void
    {
        $translator = (new TranslatorFactory(self::DICTIONARY))->translator;
        $translator->addFile('json', 'm', $this->json(['k' => 'Hello']), 'en');

        $translator->addFile('json', 'm', $this->json(['k' => ['n' => 'Bye']]), 'en');
        $this->assertSame($this->json(['k' => ['n' => 'Bye']]), $translator->getFile('json', 'm', 'en'));

        $translator->addFile('json', 'm', $this->json(['k' => 'Hi']), 'en');
        $this->assertSame($this->json(['k' => 'Hi']), $translator->getFile('json', 'm', 'en'));
    }

    #[Test]
    public function sharedMessagesSurviveChangesOfAnotherFile(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $translator = $factory->translator;
        $translator->addFile('json', 'A', $this->json(['x' => ['y' => 'Hello']]), 'en');
        $translator->addFile('json', 'B', $this->json(['z' => 'Hello']), 'en');
        $translator->getFile('json', 'B', 'ru');
        $requests = count($factory->machine->requests);

        $translator->addFile('json', 'A', $this->json(['x' => 'Bye']), 'en');

        $this->assertSame($this->json(['z' => 'Привет']), $translator->getFile('json', 'B', 'ru'));
        $this->assertCount($requests, $factory->machine->requests, 'the translation of the shared message is kept');
    }

    #[Test]
    public function unchangedUploadKeepsEverything(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $content = $this->json(['a' => 'Hello', 'b' => ['c' => 'Bye']]);
        $factory->translator->addFile('json', 'm', $content, 'en');
        $paths = $factory->store->paths;

        $factory->translator->addFile('json', 'm', $content, 'en');

        $this->assertSame(array_keys($paths), array_keys($factory->store->paths));
    }

    #[Test]
    public function missingGroupIsReported(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello']), 'en');
        $factory->store->groups = [];

        $this->expectException(GroupNotFoundException::class);
        $factory->translator->getFile('json', 'm', 'ru');
    }

    /**
     * @param array<string, mixed> $messages
     */
    private function json(array $messages): string
    {
        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }
}
