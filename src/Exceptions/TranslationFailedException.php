<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use Exception;
use RuntimeException;
use Throwable;

/**
 * Every translation provider able to translate the direction failed.
 * The last failure is available as getPrevious().
 */
final class TranslationFailedException extends RuntimeException implements TranslatorExceptionInterface
{
    public function __construct(string $message = 'All translation providers failed.', int $code = 0, Throwable|null $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * No provider translated a text; $last is why the last of them did not.
     */
    public static function ofProviders(Exception $last): self
    {
        return new self('All translation providers failed: ' . $last->getMessage(), previous: $last);
    }
}
