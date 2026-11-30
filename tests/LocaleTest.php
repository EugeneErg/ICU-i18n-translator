<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Exceptions\InvalidLocaleException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\TranslatorFactory;

/**
 * One spelling per locale.
 *
 * @internal
 */
final class LocaleTest extends TestCase
{
    #[Test]
    public function spellingsOfOneLocaleShareTranslations(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Привет']);
        $translator = $factory->translator;

        $this->assertSame('Привет', $translator->translateText('Hello', 'ru-RU', 'EN'));
        $this->assertSame('Привет', $translator->translateText('Hello', 'ru_ru', 'en'));
        $this->assertSame('Привет', $translator->translateText('Hello', 'RU-ru', 'en'));

        $this->assertCount(1, $factory->machine->requests, 'translated once');
        $this->assertSame(['en', 'ru_RU'], array_values(array_unique(array_map(
            static fn ($translate): string => $translate->locale,
            $factory->store->translates,
        ))));
    }

    #[Test]
    public function sameLanguageInAnotherSpellingIsNotTranslated(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Привет']);

        $this->assertSame('Hello', $factory->translator->translateText('Hello', 'EN', 'en'));
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function filesUseTheSameSpelling(): void
    {
        $translator = (new TranslatorFactory(['Hello' => 'Привет']))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello"}', 'EN-us');

        $this->assertSame('{"a":"Hello"}', $translator->getFile('json', 'm', 'en_US'));
        $this->assertSame('{"a":"Привет"}', $translator->getFile('json', 'm', 'ru-ru'));
    }

    #[DataProvider('provideInvalidLocalesAreRejectedCases')]
    #[Test]
    public function invalidLocalesAreRejected(string $locale): void
    {
        $this->expectException(InvalidLocaleException::class);

        (new TranslatorFactory([]))->translator->translateText('Hello', $locale, 'en');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidLocalesAreRejectedCases(): iterable
    {
        yield 'empty' => [''];

        yield 'spaces' => ['  '];

        yield 'garbage' => ['ru/../en'];

        yield 'too long subtag' => ['ru-abcdefghijk'];
    }

    #[Test]
    public function invalidSourceLocaleIsRejected(): void
    {
        $this->expectException(InvalidLocaleException::class);

        (new TranslatorFactory([]))->translator->translateText('Hello', 'ru', '');
    }
}
