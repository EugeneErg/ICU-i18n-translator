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
use function is_bool;
use function is_string;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Flat JSON that marks machine translations, as PO marks them fuzzy:
 * key => ICU message, or key => {"message": …, "machine": true|false}.
 */
final readonly class MarkedJsonFormatter implements FormatterInterface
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
        $data = [];

        foreach ($file->first()->children as $key => $message) {
            if ($message instanceof Message) {
                $data[$key] = $message->machine === null
                    ? (string) $message->types
                    : ['message' => (string) $message->types, 'machine' => $message->machine];
            }
        }

        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        /** @var array<string, mixed> $data */
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $children = [];

        foreach ($data as $key => $value) {
            $fields = is_array($value) ? $value : ['message' => $value];
            $message = $fields['message'] ?? '';
            $machine = $fields['machine'] ?? null;
            $children[$key] = new Message(
                $this->parser->parse(is_string($message) ? $message : ''),
                machine: is_bool($machine) ? $machine : null,
            );
        }

        return TranslationFile::single($locale, new FilePathContainer($children));
    }
}
