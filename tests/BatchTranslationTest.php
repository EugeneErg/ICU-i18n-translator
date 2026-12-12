<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\BatchDictionaryTranslator;
use Tests\Support\TranslatorFactory;

use function array_slice;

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
        $this->assertSame([['Hello', 'Bye', '{0} post', '{0} posts', '2 posts', '5 posts']], $batch->batches, 'one request, each text once, the Russian few and many forms with a number of theirs');
        $this->assertSame([], $batch->singles);
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function providersWithoutBatchesGetTextsOneByOneButOnlyOnce(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->addFile('json', 'm', $this->json(self::FILE), 'en');

        $factory->translator->getFile('json', 'm', 'ru');

        $this->assertSame(['Hello', 'Bye', '{0} post', '{0} posts', '2 posts', '5 posts'], $factory->machine->requests);
    }

    #[Test]
    public function contextsAreTranslatedSeparately(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY);
        $factory = new TranslatorFactory([], new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en', 'greetings');
        $factory->translator->getFile('json', 'm', 'ru');
        $factory->translator->addFile('json', 'n', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en', 'menu');

        $factory->translator->getFile('json', 'n', 'ru');

        $this->assertSame([['Hello', 'Bye'], ['Hello', 'Bye']], $batch->batches);
    }

    #[Test]
    public function aSpoiledTextGoesToTheNextProvider(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static function (array $result): array {
            $result[2] = ['broken']; // lost the {0} of "{0} post"

            return $result;
        });
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(self::FILE), 'en');

        $file = $factory->translator->getFile('json', 'm', 'ru');

        $this->assertStringContainsString('one {# пост}', $file);
        $this->assertSame(['{0} post'], $factory->machine->requests, 'only the spoiled text is asked again');
    }

    #[Test]
    public function aWrongNumberOfTranslationsGoesToTheNextProvider(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static fn (array $result): array => array_slice($result, 1));
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$batch]);
        $factory->translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => 'Bye']), 'en');

        $this->assertSame($this->json(['a' => 'Привет', 'b' => 'Пока']), $factory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['Hello', 'Bye'], $factory->machine->requests);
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
    public function aSingleMessageUsesASingleRequest(): void
    {
        $batch = new BatchDictionaryTranslator(self::DICTIONARY, static fn (array $result): array => [...$result, [new Variable(0)]]);
        $factory = new TranslatorFactory([], new InMemoryStore(), [$batch]);

        $this->assertSame('Привет', $factory->translator->translateText('Hello', 'ru', 'en'));
        $this->assertSame(['Hello'], $batch->singles);
        $this->assertSame([], $batch->batches);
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

        // "Hello" was already translated; only "Bye" is missing, a single text needs no batch
        $this->assertSame([], $batch->batches);
        $this->assertSame(['Hello', 'Bye'], $batch->singles);
    }

    /**
     * @param array<string, mixed> $messages
     */
    private function json(array $messages): string
    {
        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }
}
