<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use Exception;
use Throwable;

class FormatNotFoundException extends Exception implements TranslatorExceptionInterface
{
    public function __construct(string $message = 'Format not found.', int $code = 0, Throwable|null $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @param list<string> $known
     */
    public static function named(string $format, array $known): self
    {
        return new self('No format "' . $format . '": the translator has ' . ($known === [] ? 'none' : implode(', ', $known)) . '.');
    }
}
