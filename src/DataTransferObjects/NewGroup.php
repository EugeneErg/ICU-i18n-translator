<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * A message to store: its ICU text ($originalPattern), what chooses a variant of it ($pattern), its language and
 * what tells it apart from the same text elsewhere ($context).
 */
final readonly class NewGroup
{
    public function __construct(
        public string $originalPattern,
        public string $pattern,
        public string $locale,
        public string|null $context = null,
    ) {
    }
}
