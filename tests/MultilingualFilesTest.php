<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Exceptions\SourceLanguageMissingException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnsupportedLanguagesException;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\MultilingualJsonFormatter;

/**
 * Files of several languages: a source and a target (XLIFF, PO) or all of them (String Catalog).
 *
 * @internal
 */
final class MultilingualFilesTest extends TestCase
{
    private const DICTIONARY = ['Hello' => 'Привет', 'Bye' => 'Пока'];

    private static function memory(): InMemoryTranslator
    {
        return new InMemoryTranslator([
            'json' => new IcuJsonFormatter(),
            'xliff' => new MultilingualJsonFormatter(FileLanguages::SourceAndTarget),
            'catalog' => new MultilingualJsonFormatter(FileLanguages::All),
        ], self::DICTIONARY);
    }

    #[Test]
    public function aBilingualFileGivesMessagesAndTranslations(): void
    {
        $memory = self::memory();

        $result = $memory->translator->addFile('xliff', 'm', '{"source": "en", "en": {"a": "Hello", "b": "Bye"}, "de": {"a": "Hallo"}}', 'fr');

        $this->assertSame(['a', 'b', 'a'], $result->imported);
        $this->assertSame('{"source":"en","en":{"a":"Hello","b":"Bye"},"de":{"a":"Hallo","b":"Пока"}}', $memory->translator->getFile('xliff', 'm', 'de'));
        $this->assertSame(['Bye'], $memory->machine->requests, 'the imported translation is not asked again');
    }

    #[Test]
    public function aBilingualExportHasTheSourceAndOneTarget(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('xliff', 'm', '{"en": {"a": "Hello"}}', 'en');

        $this->assertSame('{"source":"en","en":{"a":"Hello"},"ru":{"a":"Привет"}}', $memory->translator->getFile('xliff', 'm', 'ru'));
        $this->assertSame('{"source":"en","en":{"a":"Hello"}}', $memory->translator->getFile('xliff', 'm', 'en'), 'the source alone');
    }

    #[Test]
    public function importedTranslationsLeaveTheSourceAlone(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('xliff', 'm', '{"en": {"a": "Hello"}}', 'en');

        $result = $memory->translator->importTranslations('xliff', 'm', '{"source": "en", "en": {"a": "Changed"}, "ru": {"a": "Здравствуйте"}}', 'ru');

        $this->assertSame(['a'], $result->imported);
        $this->assertSame([], $result->skipped, 'the source of an agency file is not an error');
        $this->assertSame('{"source":"en","en":{"a":"Hello"},"ru":{"a":"Здравствуйте"}}', $memory->translator->getFile('xliff', 'm', 'ru'));
    }

    #[Test]
    public function aFileOfAllLanguagesHasEveryRequestedOne(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('catalog', 'm', '{"source": "en", "en": {"a": "Hello"}, "de": {"a": "Hallo"}}', 'en');

        $this->assertSame(
            '{"source":"en","en":{"a":"Hello"},"de":{"a":"Hallo"},"ru":{"a":"Привет"}}',
            $memory->translator->getFile('catalog', 'm', 'de', 'ru', 'en', 'de'),
        );
        $this->assertSame('{"source":"en","en":{"a":"Hello"}}', $memory->translator->getFile('catalog', 'm'));
    }

    #[Test]
    public function aFileOfOneLanguageIsAskedForOne(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('json', 'm', '{"a": "Hello"}', 'en');

        $this->expectException(UnsupportedLanguagesException::class);
        $this->expectExceptionMessage('The format holds one target language, asked for: ru, de.');

        $memory->translator->getFile('json', 'm', 'ru', 'de');
    }

    #[Test]
    public function aBilingualFileIsAskedForOneTarget(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('xliff', 'm', '{"en": {"a": "Hello"}}', 'en');

        $this->expectException(UnsupportedLanguagesException::class);
        $this->expectExceptionMessage('asked for: none.');

        $memory->translator->getFile('xliff', 'm');
    }

    #[Test]
    public function anEmptyFileOfAllLanguagesNeedsALanguage(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('catalog', 'm', '{"en": {}}', 'en');

        $this->expectException(UnsupportedLanguagesException::class);
        $this->expectExceptionMessage('The format holds any number of languages, asked for: none.');

        $memory->translator->getFile('catalog', 'm');
    }

    #[Test]
    public function aTranslationIsNotASource(): void
    {
        $this->expectException(SourceLanguageMissingException::class);
        $this->expectExceptionMessage('no messages in its source language en; import it with importTranslations()');

        self::memory()->translator->addFile('xliff', 'm', '{"source": "en", "ru": {"a": "Привет"}}', 'ru');
    }

    #[Test]
    public function languagesOfTheFileAreNormalized(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('catalog', 'm', '{"source": "en-US", "en-US": {"a": "Hello"}, "de-DE": {"a": "Hallo"}}', 'en');

        $this->assertSame('{"source":"en_US","en_US":{"a":"Hello"},"de_DE":{"a":"Hallo"}}', $memory->translator->getFile('catalog', 'm', 'de-DE'));
    }
}
