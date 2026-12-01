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
 * Flat JSON whose messages may say more: key => ICU message, or key => {message, context, note}.
 */
final readonly class NotedJsonFormatter implements FormatterInterface
{
    public function __construct(private Parser $parser = new Parser())
    {
    }

    private static function text(mixed $value): string|null
    {
        return is_string($value) ? $value : null;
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
                $data[$key] = $message->note === null
                    ? (string) $message->types
                    : ['message' => (string) $message->types, 'note' => $message->note];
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
            $children[$key] = new Message(
                $this->parser->parse(self::text($fields['message'] ?? null) ?? ''),
                self::text($fields['context'] ?? null),
                self::text($fields['note'] ?? null),
            );
        }

        return TranslationFile::single($locale, new FilePathContainer($children));
    }
}
