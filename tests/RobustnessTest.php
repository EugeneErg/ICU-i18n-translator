<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\LostPlaceholderException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\CallbackTranslator;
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
