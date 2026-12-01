<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * MultilingualJsonFormatter that writes over a file: what the file holds besides the
 * languages written ("comment", other languages) stays.
 */
final readonly class MergingJsonFormatter implements MergingFormatterInterface
{
    private MultilingualJsonFormatter $json;

    public function __construct(FileLanguages $languages)
    {
        $this->json = new MultilingualJsonFormatter($languages);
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

    public function formatOver(TranslationFile $file, string $base): string
    {
        /** @var array<string, mixed> $current */
        $current = json_decode($base, true, 512, JSON_THROW_ON_ERROR);

        /** @var array<string, mixed> $written */
        $written = json_decode($this->json->format($file), true, 512, JSON_THROW_ON_ERROR);

        return (string) json_encode([...$current, ...$written], JSON_UNESCAPED_UNICODE);
    }
}
