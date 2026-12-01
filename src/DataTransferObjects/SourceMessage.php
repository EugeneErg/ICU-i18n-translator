<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * A message to translate whole: its ICU pattern and what it is about.
 */
final readonly class SourceMessage
{
    public function __construct(
        public string $message,
        public string|null $context = null,
    ) {
    }
}
