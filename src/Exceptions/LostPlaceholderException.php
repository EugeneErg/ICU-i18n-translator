<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * A translation provider dropped or invented an argument placeholder.
 */
final class LostPlaceholderException extends RuntimeException implements TranslatorExceptionInterface
{
    /**
     * @param list<int> $expected
     * @param list<int> $actual
     */
    public function __construct(array $expected, array $actual)
    {
        parent::__construct(
            'Translation changed argument placeholders: expected [' . implode(', ', $expected) . '], got [' . implode(', ', $actual) . '].',
        );
    }
}
