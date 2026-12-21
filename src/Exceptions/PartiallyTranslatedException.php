<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use RuntimeException;

/**
 * Some variants of a batch were translated, and no provider translated the others.
 *
 * @internal
 */
final class PartiallyTranslatedException extends RuntimeException implements TranslatorExceptionInterface
{
    /**
     * @param array<int, Types> $translated translations by the index of their variant
     */
    public function __construct(public readonly array $translated, public readonly TranslationFailedException $failure)
    {
        parent::__construct($failure->getMessage(), 0, $failure);
    }
}
