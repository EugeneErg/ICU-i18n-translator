<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use InvalidArgumentException;

/**
 * The key is neither a variant of the message nor a plural form slot of the language.
 */
final class UnknownTranslateKeyException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    public function __construct(string $key, string $locale)
    {
        parent::__construct('Unknown translate key "' . $key . '" for locale "' . $locale . '".');
    }
}
