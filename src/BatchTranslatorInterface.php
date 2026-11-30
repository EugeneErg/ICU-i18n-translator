<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;

/**
 * A provider that translates many texts in one request. getFile() sends every
 * missing variant of the file (grouped by source language and context) at once.
 * Providers implementing only TranslatorInterface get the texts one by one.
 */
interface BatchTranslatorInterface extends TranslatorInterface
{
    /**
     * @param list<array<string|Variable>> $patterns
     *
     * @return list<array<string|Variable>> translations in the same order
     */
    public function translateBatch(
        array $patterns,
        string $fromLocale,
        string $toLocale,
        string|null $context = null,
    ): array;
}
