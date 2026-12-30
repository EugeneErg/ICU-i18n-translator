<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\CallbackTranslator;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\TranslatorFactory;

/**
 * Provider failures, same-language requests and invalid input.
 *
 * @internal
 */
final class RobustnessTest extends TestCase
{
    private const DICTIONARY = ['Hello' => 'Привет', ' items' => ' элементов'];

    #[Test]
    public function sameLanguageNeverCallsAProvider(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);

        $this->assertSame('Hello', $factory->translator->translateMessage('Hello', [], 'en', 'en'));
        $this->assertSame('Hello', $factory->translator->translateMessage('Hello', [], 'en', 'en'));
        $this->assertSame([], $factory->machine->requests);
        $this->assertCount(1, $factory->store->groupTranslates, 'the message is registered once');
    }

    #[Test]
    public function failingProviderIsSkipped(): void
    {
        $failing = new CallbackTranslator(static fn (): array => throw new RuntimeException('quota exceeded'));
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$failing]);

        $this->assertSame('Привет', $factory->translator->translateMessage('Hello', [], 'ru', 'en'));
        $this->assertSame(1, $failing->calls);
    }

    /**
     * DeepL, Google Cloud, Azure, Amazon and LibreTranslate ask the service for its languages: a wrong key fails there.
     */
    #[Test]
    public function providerThatCannotSayWhatItTranslatesIsSkipped(): void
    {
        $refusing = new CallbackTranslator(static fn (array $pattern): array => $pattern, supports: new RuntimeException('HTTP 403: wrong key'));
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$refusing]);
        $factory->translator->addFile('json', 'app', '{"hello":"Hello","items":" items"}', 'en');

        $this->assertSame('Привет', $factory->translator->translateText('Hello', 'ru', 'en'));
        $this->assertSame(['hello' => 'Привет', 'items' => ' элементов'], json_decode($factory->translator->getFile('json', 'app', 'ru'), true));
        $this->assertSame(0, $refusing->calls);
    }

    #[Test]
    public function messageProviderThatCannotSayWhatItTranslatesIsSkipped(): void
    {
        $refusing = new CallbackMessageTranslator(static fn (): string => 'never', supports: new RuntimeException('HTTP 403: wrong key'));
        $next = new CallbackMessageTranslator(static fn (): string => 'Здравствуйте');
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$refusing, $next]);
        $factory->translator->addFile('json', 'app', '{"hello":"Hello"}', 'en');

        $this->assertSame(['hello' => 'Здравствуйте'], json_decode($factory->translator->getFile('json', 'app', 'ru'), true));
        $this->assertSame([], $refusing->requests);
    }

    /**
     * The answer of a provider of whole messages is checked by what the providers of texts can do.
     */
    #[Test]
    public function messageIsTakenWhenNoProviderOfTextsCanBeAsked(): void
    {
        $messages = new CallbackMessageTranslator(static fn (): string => 'Здравствуйте');
        $translator = $this->translatorWith([$messages, new CallbackTranslator(static fn (array $pattern): array => $pattern, supports: new RuntimeException('down'))]);

        $this->assertSame('Здравствуйте', $translator->translateMessage('Hello', [], 'ru', 'en'));
    }

    /**
     * The next provider hides it: nobody would learn of an expired key.
     */
    #[Test]
    public function failedProviderIsLogged(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $records = [];

            /**
             * @param array<mixed> $context
             */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                TestCase::assertInstanceOf(RuntimeException::class, $context['exception'] ?? null);
                $values = array_filter($context, is_string(...));
                $this->records[] = (\is_string($level) ? $level : '') . ': ' . strtr((string) $message, array_combine(array_map(static fn (int|string $key): string => '{' . $key . '}', array_keys($values)), $values));
            }
        };
        $fails = static fn (): never => throw new RuntimeException('no answer');
        $key = new RuntimeException('wrong key');
        $memory = new InMemoryTranslator([], ['Hello' => 'Привет'], [
            new CallbackMessageTranslator(static fn (): string => '', supports: $key),
            new CallbackMessageTranslator($fails),
            new CallbackTranslator(static fn (array $pattern): array => $pattern, supports: $key),
            new CallbackTranslator($fails),
        ], logger: $logger);

        $this->assertSame('Привет', $memory->translator->translateMessage('Hello', [], 'ru', 'en'));
        $this->assertSame([
            'warning: Translation provider ' . CallbackMessageTranslator::class . ' failed (en to ru): wrong key',
            'warning: Translation provider ' . CallbackMessageTranslator::class . ' failed (en to ru): no answer',
            'warning: Translation provider ' . CallbackTranslator::class . ' failed (en to ru): wrong key',
            'warning: Translation provider ' . CallbackTranslator::class . ' failed (en to ru): no answer',
        ], $logger->records);
    }

    #[Test]
    public function errorsNameWhatIsMissing(): void
    {
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter(), 'po' => new IcuJsonFormatter()]);
        $messages = [];

        foreach ([
            static fn (): string => $memory->translator->getFile('jsn', 'app', 'ru'),
            static fn (): string => (new InMemoryTranslator())->translator->getFile('jsn', 'app', 'ru'),
            static fn (): string => $memory->translator->getFile('json', 'app', 'ru'),
            static fn (): array => $memory->translator->getTranslates(new GroupId('7'), 'ru'),
            fn (): string => $this->translatorWith([])->translateMessage('Hello', [], 'ru', 'en'),
            fn (): string => $this->translatorWith([])->translateText('Hello', 'ru'),
        ] as $call) {
            try {
                $call();
            } catch (TranslatorExceptionInterface $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame([
            'No format "jsn": the translator has json, po.',
            'No format "jsn": the translator has none.',
            'No file "app" is stored: give its messages with addFile() first.',
            'No group with the id "7".',
            'No provider translates from "en" into "ru".',
            'No provider translates into "ru".',
        ], $messages);
    }

    #[Test]
    public function reasonOfTheOnlyProviderThatCannotBeAskedIsTold(): void
    {
        $this->expectException(TranslationFailedException::class);
        $this->expectExceptionMessage('HTTP 403: wrong key');

        $this->translatorWith([new CallbackTranslator(static fn (array $pattern): array => $pattern, supports: new RuntimeException('HTTP 403: wrong key'))])
            ->translateText('Hello', 'ru', 'en');
    }

    #[Test]
    public function providerLosingAPlaceholderIsSkipped(): void
    {
        $dropping = new CallbackTranslator(static fn (array $pattern): array => array_values(array_filter($pattern, 'is_string')));
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$dropping]);

        $this->assertSame('5 элементов', $factory->translator->translateMessage('{n, number} items', ['n' => 5], 'ru', 'en'));
        $this->assertSame(1, $dropping->calls);
    }

    #[Test]
    public function providerInventingAPlaceholderIsSkipped(): void
    {
        $inventing = new CallbackTranslator(static fn (array $pattern): array => [...$pattern, new Variable(7)]);
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$inventing]);

        $this->assertSame('5 элементов', $factory->translator->translateMessage('{n, number} items', ['n' => 5], 'ru', 'en'));
    }

    #[Test]
    public function allProvidersFailing(): void
    {
        $translator = $this->translatorWith([
            new CallbackTranslator(static fn (array $pattern): array => [...$pattern, new Variable(3)]),
        ]);

        try {
            $translator->translateMessage('{n, number} items', ['n' => 5], 'ru', 'en');
            self::fail('Exception expected');
        } catch (TranslationFailedException $exception) {
            $this->assertInstanceOf(LostPlaceholderException::class, $exception->getPrevious());
            $this->assertStringContainsString('expected [0], got [0, 3]', $exception->getMessage());
        }
    }

    #[Test]
    public function noProviderForTheDirection(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        $this->translatorWith([new CallbackTranslator(static fn (array $p): array => $p, supports: false)])
            ->translateMessage('Hello', [], 'ru', 'en');
    }

    #[Test]
    public function noProviderToDetectTheLanguage(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        $this->translatorWith([new CallbackTranslator(static fn (array $p): array => $p, supports: false)])->translateText('Hello', 'ru');
    }

    #[Test]
    public function everyDetectingProviderFailing(): void
    {
        $this->expectException(TranslationFailedException::class);
        $this->expectExceptionMessage('could not detect the language');

        $this->translatorWith([new CallbackTranslator(static fn (array $p): array => $p, detectedLocale: '')])->translateText('Hello', 'ru');
    }

    #[Test]
    public function undetectedLanguageTriesTheNextProvider(): void
    {
        $blind = new CallbackTranslator(static fn (array $p): array => $p, detectedLocale: '');
        $factory = new TranslatorFactory(self::DICTIONARY, new InMemoryStore(), [$blind]);

        $this->assertSame('Привет', $factory->translator->translateText('Hello', 'ru'));
        $group = reset($factory->store->groups);
        $this->assertNotFalse($group);
        $this->assertSame('en', $group->locale);
    }

    #[Test]
    public function detectedSameLanguageKeepsTheText(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);

        $this->assertSame('Hello', $factory->translator->translateText('Hello', 'en'));
        $this->assertCount(1, $factory->store->groupTranslates);
    }

    #[Test]
    public function knownTranslationRevealsTheSourceLanguage(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY + ['Привет' => 'Hello']);
        $factory->translator->translateText('Hello', 'ru', 'en');

        // "Привет" is a stored Russian translation, so no detection is needed
        $this->assertSame('Hello', $factory->translator->translateText('Привет', 'en'));
        $this->assertCount(2, $factory->store->groups);
        $this->assertSame(['ru'], array_values(array_unique(array_map(
            static fn ($group): string => $group->locale,
            array_filter($factory->store->groups, static fn ($group): bool => $group->originalPattern === 'Привет'),
        ))));
    }

    #[Test]
    public function invalidMessageIsATranslatorException(): void
    {
        $this->expectException(IncorrectTransferPatternException::class);

        (new TranslatorFactory([]))->translator->translateMessage('{x, plural, one {a}', [], 'ru', 'en');
    }

    #[Test]
    public function invalidArgumentValuesAreATranslatorException(): void
    {
        $this->expectException(IncorrectTransferPatternException::class);

        (new TranslatorFactory([]))->translator->translateMessage('{d, date}', ['d' => 'not a date'], 'en', 'en');
    }

    #[Test]
    #[TestWith(['{n, number, ::bogus/x}'])]
    #[TestWith(['{n, number, ::currency/ZZZZ}'])]
    public function aFormatIcuDoesNotKnowIsATranslatorException(string $message): void
    {
        $this->expectException(IncorrectTransferPatternException::class);

        (new TranslatorFactory([]))->translator->translateMessage($message, ['n' => 1], 'en', 'en');
    }

    #[Test]
    public function paginationMustBePositive(): void
    {
        $translator = (new TranslatorFactory([]))->translator;

        foreach ([[0, 1], [10, 0]] as [$size, $page]) {
            foreach ([$translator->getGroups(...), $translator->getFiles(...)] as $list) {
                try {
                    $list($size, $page);
                    self::fail('Exception expected');
                } catch (InvalidPaginationException $exception) {
                    $this->assertStringContainsString('must be positive', $exception->getMessage());
                }
            }
        }
    }

    #[Test]
    public function deletingATranslateRemovesItsLinks(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->translateMessage('Hello', [], 'ru', 'en');
        $russian = array_values(array_filter($factory->store->translates, static fn ($t): bool => $t->locale === 'ru'))[0];

        $factory->translator->deleteTranslate($russian->id);

        $this->assertCount(1, $factory->store->groupTranslates);
        $this->assertSame('Привет', $factory->translator->translateMessage('Hello', [], 'ru', 'en'), 'translated again');
    }

    /**
     * @param list<CallbackMessageTranslator|CallbackTranslator> $providers
     */
    private function translatorWith(array $providers): Translator
    {
        $store = new InMemoryStore();

        return new Translator(
            readGroupRepository: new InMemoryGroupRepository($store),
            writeGroupRepository: new InMemoryGroupRepository($store),
            readTranslateRepository: new InMemoryTranslateRepository($store),
            writeTranslateRepository: new InMemoryTranslateRepository($store),
            writeGroupTranslateRepository: new InMemoryGroupTranslateRepository($store),
            readPathRepository: new InMemoryPathRepository($store),
            writePathRepository: new InMemoryPathRepository($store),
            parser: new Parser(),
            translators: $providers,
            formatters: [],
        );
    }
}
