<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use InvalidArgumentException;

/**
 * updateFile() for a format that only writes files from scratch.
 */
final class FormatCannotMergeException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    public function __construct(string $format, string|null $message = null)
    {
        parent::__construct($message ?? 'The format "' . $format . '" cannot update an existing file: use getFile().');
    }

    public static function withTemplate(string $format): self
    {
        return new self($format, 'The format "' . $format . '" cannot update a file from a template: use updateFile().');
    }
}
