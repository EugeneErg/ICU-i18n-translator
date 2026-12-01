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
 * JSON file: nested objects of message name => ICU message.
 */
final readonly class IcuJsonFormatter implements FormatterInterface
{
    public function __construct(private Parser $parser = new Parser())
    {
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;
    }

    public function format(TranslationFile $file): string
    {
        return (string) json_encode($this->tree($file->first()), JSON_UNESCAPED_UNICODE);
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        /** @var array<array-key, mixed> $messages */
        $messages = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        return TranslationFile::single($locale, $this->container($messages));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function tree(FilePathContainer $file): array
    {
        $result = [];

        foreach ($file->children as $name => $child) {
            $result[$name] = $child instanceof FilePathContainer ? $this->tree($child) : (string) $child->types;
        }

        return $result;
    }

    /**
     * @param array<array-key, mixed> $messages
     */
    private function container(array $messages): FilePathContainer
    {
        $children = [];

        foreach ($messages as $name => $value) {
            $children[$name] = is_array($value)
                ? $this->container($value)
                : new Message($this->parser->parse(is_string($value) ? $value : ''));
        }

        return new FilePathContainer($children);
    }
}
