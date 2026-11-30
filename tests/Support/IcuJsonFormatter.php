<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\ICUMessageFormatParser\Parser;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Flat JSON file: message name => ICU message.
 */
final readonly class IcuJsonFormatter implements FormatterInterface
{
    public function __construct(private Parser $parser = new Parser())
    {
    }

    public function format(FilePathContainer $file): string
    {
        $messages = [];

        foreach ($file->children as $name => $child) {
            $messages[$name] = $child instanceof FilePathContainer ? $this->format($child) : (string) $child;
        }

        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }

    public function parse(string $content): FilePathContainer
    {
        /** @var array<string, string> $messages */
        $messages = json_decode($content, true, 512, JSON_THROW_ON_ERROR);

        return new FilePathContainer(array_map($this->parser->parse(...), $messages));
    }
}
