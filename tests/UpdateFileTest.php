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
use Tests\Support\TemplateJsonFormatter;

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
            'templated' => new TemplateJsonFormatter(FileLanguages::All),
        ], ['Hello' => 'Привет', 'Bye' => 'Пока']);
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
    public function aFileIsBroughtUpToDateWithItsTemplate(): void
    {
        $memory = self::memory();
        $template = '{"comment":"from the template","source":"en","en":{"a":"Hello","b":"Bye"}}';
        $memory->translator->addFile('templated', 't', $template, 'en');
        $base = '{"comment":"mine","source":"en","en":{"a":"Hello"},"de":{"a":"Hallo"}}';
        $memory->translator->importTranslations('templated', 't', $base, 'en');

        $this->assertSame(
            '{"comment":"mine","source":"en","en":{"a":"Hello","b":"Bye"},"ru":{"a":"Привет","b":"Пока"}}',
            $memory->translator->updateFileFromTemplate('templated', 't', $base, $template, 'ru'),
            'the messages of the template, the comment of the file',
        );
        $this->assertSame(
            '{"comment":"mine","source":"en","en":{"a":"Hello","b":"Bye"},"de":{"a":"Hallo","b":"Пока"}}',
            $memory->translator->updateFileFromTemplate('templated', 't', $base, $template),
            'without languages, those of the file',
        );
    }

    #[Test]
    public function aFormatWithoutTemplatesIsRefused(): void
    {
        $this->expectException(FormatCannotMergeException::class);
        $this->expectExceptionMessage('The format "catalog" cannot update a file from a template: use updateFile().');

        self::memory()->translator->updateFileFromTemplate('catalog', 'm', self::CATALOG, self::CATALOG, 'ru');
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
