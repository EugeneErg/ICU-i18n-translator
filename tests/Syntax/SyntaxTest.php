<?php

declare(strict_types=1);

namespace Tests\Syntax;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Syntax\IcuSyntax;
use EugeneErg\IcuI18nTranslator\Syntax\TextSyntax;
use EugeneErg\ICUMessageFormatParser\Parser;
use InvalidArgumentException;
use MessageFormatter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class SyntaxTest extends TestCase
{
    #[Test]
    public function icuIsTakenAsItIs(): void
    {
        $syntax = new IcuSyntax();
        $message = "{count, plural, one {Don't lose # file} other {Don't lose # files}}";

        $back = $syntax->fromIcu($syntax->toIcu($message, 'en'), 'en');

        $this->assertSame(MessageFormatter::formatMessage('en', $message, ['count' => 2]), MessageFormatter::formatMessage('en', $back, ['count' => 2]));
    }

    #[Test]
    public function invalidIcuIsATranslatorError(): void
    {
        $this->expectException(IncorrectTransferPatternException::class);

        (new IcuSyntax())->toIcu('{count, plural', 'en');
    }

    #[Test]
    public function textHasNoPlaceholders(): void
    {
        $syntax = new TextSyntax();
        $text = "It's {not} a #placeholder";
        $message = $syntax->toIcu($text, 'en');

        $this->assertSame($text, MessageFormatter::formatMessage('en', (string) $message, []));
        $this->assertSame($text, $syntax->fromIcu($message, 'en'));
    }

    #[Test]
    public function aTranslatedPlaceholderStaysAsWritten(): void
    {
        $this->assertSame('Hi {0}!', (new TextSyntax())->fromIcu((new Parser())->parse('Hi {0}!'), 'en'));
    }

    #[Test]
    public function aFileKnowsItsLanguages(): void
    {
        $en = new FilePathContainer();
        $ru = new FilePathContainer();
        $file = new TranslationFile('en', ['ru' => $ru, 'en' => $en]);

        $this->assertSame($en, $file->source());
        $this->assertSame(['ru' => $ru], $file->translations());
        $this->assertSame(['ru'], $file->targetLocales());
        $this->assertSame($ru, $file->first());
        $this->assertSame('ru', $file->firstLocale());
        $this->assertNull((new TranslationFile('en', ['ru' => $ru]))->source());
        $this->assertSame(['en' => $en], TranslationFile::single('en', $en)->trees);
    }

    #[Test]
    public function aFileHasALanguage(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TranslationFile('en', []);
    }
}
