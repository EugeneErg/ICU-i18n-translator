<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use InvalidArgumentException;

final class InvalidLocaleException extends InvalidArgumentException implements TranslatorExceptionInterface
{
    public function __construct(string $locale)
    {
        parent::__construct('Invalid locale "' . $locale . '".');
    }
}
