<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use Exception;
use Throwable;

class IncorrectTransferPatternException extends Exception implements TranslatorExceptionInterface
{
    public function __construct(string $message = 'Incorrect transfer pattern.', int $code = 0, Throwable|null $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    /**
     * @param non-empty-list<string> $arguments arguments of a translation that its message has not
     */
    public static function unknownArguments(array $arguments): self
    {
        return new self('The message has no arguments ' . implode(', ', array_map(static fn (string $name): string => '{' . $name . '}', $arguments)) . '.');
    }
}
