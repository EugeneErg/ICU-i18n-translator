<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * What a message is stored under, besides its language.
 */
final readonly class GroupKey
{
    public function __construct(
        public string $originalPattern,
        public string|null $context = null,
    ) {
    }
}
