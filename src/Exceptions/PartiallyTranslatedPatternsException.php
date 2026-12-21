<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use RuntimeException;

/**
 * Some texts of a batch were translated by the providers, and none translated the others.
 *
 * @internal
 */
final class PartiallyTranslatedPatternsException extends RuntimeException implements TranslatorExceptionInterface
{
    /**
     * @param array<int, list<string|Variable>> $translated translations by the index of their text
     */
    public function __construct(public readonly array $translated, public readonly TranslationFailedException $failure)
    {
        parent::__construct($failure->getMessage(), 0, $failure);
    }
}
