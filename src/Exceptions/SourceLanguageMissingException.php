<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * addFile() of a file that has no messages in its source language: a translation only,
 * which importTranslations() is for.
 */
final class SourceLanguageMissingException extends RuntimeException implements TranslatorExceptionInterface
{
    public function __construct(string $sourceLocale)
    {
        parent::__construct("The file has no messages in its source language {$sourceLocale}; import it with importTranslations().");
    }
}
