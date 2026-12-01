<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * A message to translate whole: its ICU pattern, where it is used ($context, the same for
 * every translation of it) and what the file explains about it ($note, for a translator).
 */
final readonly class SourceMessage
{
    public function __construct(
        public string $message,
        public string|null $context = null,
        public string|null $note = null,
    ) {
    }
}
