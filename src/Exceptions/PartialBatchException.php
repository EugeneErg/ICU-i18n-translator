<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Exceptions;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use RuntimeException;
use Throwable;

/**
 * Thrown by a batch provider that translated some texts of a batch and not the others: the ones it did are kept,
 * only the rest go to the next provider. Without it one text a provider cannot translate costs the whole batch.
 */
final class PartialBatchException extends RuntimeException implements TranslatorExceptionInterface
{
    /**
     * @param array<int, array<string|Variable>> $translated translations by the position of their text in the batch
     * @param Throwable $reason why the others were not translated
     */
    public function __construct(public readonly array $translated, Throwable $reason)
    {
        parent::__construct($reason->getMessage(), 0, $reason);
    }
}
