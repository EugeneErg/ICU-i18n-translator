<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Exceptions\FormatCannotMergeException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnsupportedLanguagesException;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\MergingJsonFormatter;

/**
 * updateFile(): the stored texts written into the file as it is now, and the languages
 * importTranslations() takes from a file of several.
 *
 * @internal
 */
final class UpdateFileTest extends TestCase
{
    private const CATALOG = '{"comment":"keep me","source":"en","en":{"a":"Hello"},"de":{"a":"Hallo"},"ja":{"a":"こんにちは"}}';

    private static function memory(): InMemoryTranslator
    {
        $memory = new InMemoryTranslator([
            'json' => new IcuJsonFormatter(),
            'catalog' => new MergingJsonFormatter(FileLanguages::All),
            'single' => new MergingJsonFormatter(FileLanguages::One),
        ], ['Hello' => 'Привет']);
        $memory->translator->addFile('catalog', 'm', self::CATALOG, 'en');

        return $memory;
    }

    #[Test]
    public function theLanguagesAskedForAreWrittenAndTheRestOfTheFileStays(): void
    {
        $this->assertSame(
            '{"comment":"keep me","source":"en","en":{"a":"Hello"},"de":{"a":"Hallo"},"ja":{"a":"こんにちは"},"ru":{"a":"Привет"}}',
            self::memory()->translator->updateFile('catalog', 'm', self::CATALOG, 'ru'),
        );
    }

    #[Test]
    public function withoutLanguagesTheOnesOfTheFileAreUpdated(): void
    {
        $memory = self::memory();
        $memory->translator->importTranslations('catalog', 'm', '{"source":"en","de":{"a":"Guten Tag"}}', 'en');

        $this->assertSame(
            '{"comment":"keep me","source":"en","en":{"a":"Hello"},"de":{"a":"Guten Tag"},"ja":{"a":"こんにちは"}}',
            $memory->translator->updateFile('catalog', 'm', self::CATALOG),
        );
        $this->assertSame([], $memory->machine->requests);
    }

    #[Test]
    public function aFormatWithoutMergingIsRefused(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('json', 'j', '{"a": "Hello"}', 'en');

        $this->expectException(FormatCannotMergeException::class);
        $this->expectExceptionMessage('"json" cannot update an existing file');

        $memory->translator->updateFile('json', 'j', '{"a": "Hello"}', 'ru');
    }

    #[Test]
    public function aFileOfOneLanguageNeedsItsLanguage(): void
    {
        $memory = self::memory();
        $memory->translator->addFile('single', 's', '{"en": {"a": "Hello"}}', 'en');

        $this->expectException(UnsupportedLanguagesException::class);

        $memory->translator->updateFile('single', 's', '{"ru": {"a": "Привет"}}');
    }

    #[Test]
    public function importTakesOnlyTheLanguagesAskedFor(): void
    {
        $memory = self::memory();

        $result = $memory->translator->importTranslations('catalog', 'm', '{"source":"en","de":{"a":"Guten Tag"},"ja":{"a":"やあ"}}', 'en', only: ['ja']);

        $this->assertSame(['a'], $result->imported);
        $this->assertSame('{"source":"en","en":{"a":"Hello"},"de":{"a":"Hallo"},"ja":{"a":"やあ"}}', $memory->translator->getFile('catalog', 'm', 'de', 'ja'));
    }
}
