<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\BatchDictionaryTranslator;
use Tests\Support\TranslatorFactory;

use const JSON_UNESCAPED_UNICODE;

/**
 * getFile() sends all missing variants of the file in one request.
 *
 * @internal
 */
final class BatchTranslationTest extends TestCase
{
    private const DICTIONARY = ['Hello' => 'Привет', 'Bye' => 'Пока', ' posts' => ' постов', ' post' => ' пост'];

    private const FILE = [
        'a' => 'Hello',
        'b' => ['c' => 'Hello', 'd' => 'Bye'],
        'p' => '{count, plural, one {# post} other {# posts}}',
    ];

    #[Test]
    public function fileIsTranslatedInOneRequest(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY);
        $factory = new TranslatorFactory([], new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(self::FILE), 'en');

        $file = $factory->translator->getFile('json', 'm', 'ru');

        $this->assertSame(
            $this->json(['a' => 'Привет', 'b' => ['c' => 'Привет', 'd' => 'Пока'], 'p' => '{count, plural, one {# пост} other {# постов}}']),
            $file,
        );
        $this->assertSame([['Hello', 'Bye', '{0} post', '{0} posts', '2 posts', '5 posts']], $batch->texts(), 'one request, each text once, the Russian few and many forms with a number of theirs');
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function theSameTextIsAskedOnlyOnce(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->addFile('json', 'm', $this->json(self::FILE), 'en');

        $factory->translator->getFile('json', 'm', 'ru');

        $this->assertSame(['Hello', 'Bye', '{0} post', '{0} posts', '2 posts', '5 posts'], $factory->machine->requests);
    }

    #[Test]
    public function aTextIsTranslatedOnceInEachContext(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY);
        $factory = new TranslatorFactory([], new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Hello', 'c' => 'Hello']), 'en', contexts: ['b' => 'menu']);

        $factory->translator->getFile('json', 'm', 'ru');

        $this->assertCount(1, $batch->requests, 'one request, whatever contexts there are');
        $this->assertEquals([
            new SourceText(['Hello'], keys: ['a', 'c']),
            new SourceText(['Hello'], 'menu', keys: ['b']),
        ], $batch->requests[0]->texts);
    }

    #[Test]
    public function aSpoiledTextGoesToTheNextProvider(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static function (array $result): array {
            $result[2] = new Translated(['broken']); // lost the {0} of "{0} post"

            return $result;
        });
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(self::FILE), 'en');

        $file = $factory->translator->getFile('json', 'm', 'ru');

        $this->assertStringContainsString('one {# пост}', $file);
        $this->assertSame(['{0} post'], $factory->machine->requests, 'only the spoiled text is asked again');
    }

    #[Test]
    public function aTextMissingInTheResultGoesToTheNextProvider(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static fn (array $result): array => [1 => $result[1]]);
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en');

        $this->assertSame($this->json(['a' => 'Привет', 'b' => 'Пока']), $factory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['Hello'], $factory->machine->requests);
    }

    #[Test]
    public function aFailingBatchGoesToTheNextProvider(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static fn (): array => throw new RuntimeException('timeout'));
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en');

        $this->assertSame($this->json(['a' => 'Привет', 'b' => 'Пока']), $factory->translator->getFile('json', 'm', 'ru'));
    }

    #[Test]
    public function storedTranslationsAreNotRequestedAgain(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY);
        $factory = new TranslatorFactory([], new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en');
        $factory->translator->translateText('Hello', 'ru', 'en');

        $factory->translator->getFile('json', 'm', 'ru');
        $factory->translator->getFile('json', 'm', 'ru');

        $this->assertSame([['Hello'], ['Bye']], $batch->texts());
    }

    /**
     * @param array<string, mixed> $messages
     */
    private function json(array $messages): string
    {
        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }
}
