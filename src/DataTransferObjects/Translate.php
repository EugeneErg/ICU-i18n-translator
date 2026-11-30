<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

final readonly class Translate
{
    /**
     * @param array<string, array<string, string|string[]|null>> $cases selector choices of the slot
     * @param string|null $pattern own translation of the slot, null when it has none
     * @param string|null $inheritedFrom for a plural form slot without own translation: the key whose translation is used instead
     * @param bool $needsReview the slot is a plural form of the language that has no own translation yet
     * @param bool|null $machine whether the own translation was made by a provider (null: no own translation)
     */
    public function __construct(
        public array $cases,
        public string|null $pattern = null,
        public string|null $inheritedFrom = null,
        public bool $needsReview = false,
        public bool|null $machine = null,
    ) {
    }
}
