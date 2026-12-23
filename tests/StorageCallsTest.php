<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Tests\Support\IcuJsonFormatter;

use function is_string;

/**
 * Every call of a repository is a query or a few: their number must not grow with the number of messages.
 *
 * @internal
 */
final class StorageCallsTest extends TestCase
{
    private int $calls = 0;

    #[Test]
    public function theyDoNotDependOnTheNumberOfMessages(): void
    {
        $few = $this->measure(5);
        $many = $this->measure(200);

        $this->assertSame($few, $many);
        $this->assertSame([
            'import' => 10,
            'import again' => 5,
            'export' => 11,
            'export again' => 5,
            'import of translations' => 9,
            'import of changed translations' => 10,
            'machine keys' => 5,
        ], $many);
    }

    /**
     * @return array<string, int> calls by operation
     */
    private function measure(int $messages): array
    {
        $file = [];

        for ($number = 0; $number < $messages; ++$number) {
            $file['section' . $number % 3]['key' . $number] = $number % 4 === 0
                ? '{n, plural, one {# item ' . $number . '} other {# items ' . $number . '}}'
                : 'Text ' . $number;
        }

        $source = (string) json_encode($file);
        $translator = $this->translator();
        $result = [];
        $measured = function (string $name, callable $operation) use (&$result): string {
            $this->calls = 0;
            $answer = $operation();
            $result[$name] = $this->calls;

            return is_string($answer) ? $answer : '';
        };
        $measured('import', static fn () => $translator->addFile('json', 'm', $source, 'en'));
        $measured('import again', static fn () => $translator->addFile('json', 'm', $source, 'en'));
        $translated = $measured('export', static fn () => $translator->getFile('json', 'm', 'ru'));
        $this->assertSame($translated, $measured('export again', static fn () => $translator->getFile('json', 'm', 'ru')));
        $measured('import of translations', static fn () => $translator->importTranslations('json', 'm', $translated, 'ru'));
        $changed = str_replace('Text', 'Текст', $translated);
        $measured('import of changed translations', static fn () => $translator->importTranslations('json', 'm', $changed, 'ru'));
        $this->assertSame($changed, $translator->getFile('json', 'm', 'ru'));
        $measured('machine keys', static fn () => $translator->getMachineKeys('m', 'ru'));

        return $result;
    }

    private function translator(): Translator
    {
        $store = new InMemoryStore();

        return new Translator(
            readGroupRepository: $this->counted(ReadGroupRepositoryInterface::class, new InMemoryGroupRepository($store)),
            writeGroupRepository: $this->counted(WriteGroupRepositoryInterface::class, new InMemoryGroupRepository($store)),
            readTranslateRepository: $this->counted(ReadTranslateRepositoryInterface::class, new InMemoryTranslateRepository($store)),
            writeTranslateRepository: $this->counted(WriteTranslateRepositoryInterface::class, new InMemoryTranslateRepository($store)),
            writeGroupTranslateRepository: $this->counted(WriteGroupTranslateRepositoryInterface::class, new InMemoryGroupTranslateRepository($store)),
            readPathRepository: $this->counted(ReadPathRepositoryInterface::class, new InMemoryPathRepository($store)),
            writePathRepository: $this->counted(WritePathRepositoryInterface::class, new InMemoryPathRepository($store)),
            parser: new Parser(),
            translators: [new DictionaryTranslator([])],
            formatters: ['json' => new IcuJsonFormatter()],
        );
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $interface
     * @param T $repository
     *
     * @return T
     */
    private function counted(string $interface, object $repository): object
    {
        $stub = self::createStub($interface);

        foreach ((new ReflectionClass($interface))->getMethods() as $method) {
            $stub->method($method->getName())->willReturnCallback(function (mixed ...$arguments) use ($method, $repository): mixed {
                ++$this->calls;

                return (new ReflectionMethod($repository, $method->getName()))->invoke($repository, ...$arguments);
            });
        }

        return $stub;
    }
}
