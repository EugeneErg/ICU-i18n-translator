<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\TemplateMergingFormatterInterface;

use function str_contains;

/**
 * A JSON format where "|" has no form, as in a Laravel line; with $maxMessages, a format that cannot write a file
 * of more messages at all. Over a TemplateJsonFormatter, or an IcuJsonFormatter for groups in groups.
 */
final readonly class PipeRefusingFormatter implements TemplateMergingFormatterInterface
{
    private FormatterInterface $json;

    public function __construct(FileLanguages|FormatterInterface $json, private int|null $maxMessages = null)
    {
        $this->json = $json instanceof FormatterInterface ? $json : new TemplateJsonFormatter($json);
    }

    private static function count(FilePathContainer $tree): int
    {
        $count = 0;

        foreach ($tree->children as $child) {
            $count += $child instanceof FilePathContainer ? self::count($child) : 1;
        }

        return $count;
    }

    private static function check(FilePathContainer $tree): void
    {
        foreach ($tree->children as $child) {
            if ($child instanceof FilePathContainer) {
                self::check($child);
            } elseif (str_contains((string) $child->types, '|')) {
                throw new NoFormException('"|" has no form: ' . $child->types);
            }
        }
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
        return $this->json->format($this->checked($file));
    }

    public function formatOver(TranslationFile $file, string $base): string
    {
        return $this->json instanceof TemplateMergingFormatterInterface ? $this->json->formatOver($this->checked($file), $base) : $this->format($file);
    }

    public function formatOverTemplate(TranslationFile $file, string $base, string $template): string
    {
        return $this->json instanceof TemplateMergingFormatterInterface ? $this->json->formatOverTemplate($this->checked($file), $base, $template) : $this->format($file);
    }

    private function checked(TranslationFile $file): TranslationFile
    {
        foreach ($file->trees as $tree) {
            self::check($tree);

            if ($this->maxMessages !== null && self::count($tree) > $this->maxMessages) {
                throw new NoFormException('The format holds ' . $this->maxMessages . ' messages at most.');
            }
        }

        return $file;
    }
}
