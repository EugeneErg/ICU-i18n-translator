<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;

/**
 * JSON of ICU messages whose texts are XML, as in XLIFF: <ph> is a code as a whole.
 */
final readonly class MarkupJsonFormatter implements MarkupFormatterInterface
{
    public function __construct(private IcuJsonFormatter $json = new IcuJsonFormatter())
    {
    }

    public function markup(): Markup
    {
        return new Markup(['ph']);
    }

    public function languages(): FileLanguages
    {
        return $this->json->languages();
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        return $this->json->parse($content, $locale);
    }

    public function format(TranslationFile $file): string
    {
        return $this->json->format($file);
    }
}
