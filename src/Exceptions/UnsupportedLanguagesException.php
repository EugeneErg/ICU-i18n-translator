<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\FileLanguages;
use InvalidArgumentException;

/**
 * getFile() was asked for more languages than the format holds, or for none.
 */
final class UnsupportedLanguagesException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    /**
     * @param list<string> $locales
     */
    public function __construct(FileLanguages $languages, array $locales)
    {
        parent::__construct(match ($languages) {
            FileLanguages::One, FileLanguages::SourceAndTarget => 'The format holds one target language, ',
            FileLanguages::All => 'The format holds any number of languages, ',
        } . 'asked for: ' . ($locales === [] ? 'none' : implode(', ', $locales)) . '.');
    }
}
