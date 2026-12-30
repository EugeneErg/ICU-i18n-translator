<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use Exception;
use Throwable;

class UnexpectedTranslateDirectionException extends Exception implements TranslatorExceptionInterface
{
    public function __construct(string $message = 'Unexpected translate direction.', int $code = 0, Throwable|null $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public static function noProvider(string|null $from, string $to): self
    {
        return new self('No provider translates ' . ($from === null ? '' : 'from "' . $from . '" ') . 'into "' . $to . '".');
    }
}
