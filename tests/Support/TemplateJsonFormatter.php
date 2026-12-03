<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\TemplateMergingFormatterInterface;

use function array_intersect_key;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * MergingJsonFormatter with templates: a file over its template keeps its own "comment", the rest is the template's.
 */
final readonly class TemplateJsonFormatter implements TemplateMergingFormatterInterface
{
    private MergingJsonFormatter $json;

    public function __construct(FileLanguages $languages)
    {
        $this->json = new MergingJsonFormatter($languages);
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $json): array
    {
        /** @var array<string, mixed> */
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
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
        return $this->json->formatOver($file, $base);
    }

    public function formatOverTemplate(TranslationFile $file, string $base, string $template): string
    {
        $over = self::decode($this->json->formatOver($file, $template));

        return (string) json_encode([...$over, ...array_intersect_key(self::decode($base), ['comment' => true])], JSON_UNESCAPED_UNICODE);
    }
}
