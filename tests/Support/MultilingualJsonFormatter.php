<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\ICUMessageFormatParser\Parser;

use function is_array;
use function is_string;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * {"source": "en", "en": {"a": "Hello"}, "ru": {"a": "Привет"}}: a file of several languages
 * that names them itself, like XLIFF (SourceAndTarget) or a String Catalog (All).
 */
final readonly class MultilingualJsonFormatter implements FormatterInterface
{
    public function __construct(private FileLanguages $languages, private Parser $parser = new Parser())
    {
    }

    public function languages(): FileLanguages
    {
        return $this->languages;
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        /** @var array<string, array<string, string>|string> $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $source = is_string($data['source'] ?? null) ? $data['source'] : $locale;
        $trees = [];

        foreach ($data as $key => $messages) {
            if (is_array($messages)) {
                $trees[$key] = new FilePathContainer(array_map(fn (string $message): Message => new Message($this->parser->parse($message)), $messages));
            }
        }

        return new TranslationFile($source, $trees);
    }

    public function format(TranslationFile $file): string
    {
        $data = ['source' => $file->sourceLocale];

        foreach ($file->trees as $locale => $tree) {
            $data[$locale] = array_map(static fn (FilePathContainer|Message $message): string => $message instanceof Message ? (string) $message->types : '', $tree->children);
        }

        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
