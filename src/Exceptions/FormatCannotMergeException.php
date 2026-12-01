<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use InvalidArgumentException;

/**
 * updateFile() for a format that only writes files from scratch.
 */
final class FormatCannotMergeException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    public function __construct(string $format)
    {
        parent::__construct('The format "' . $format . '" cannot update an existing file: use getFile().');
    }
}
