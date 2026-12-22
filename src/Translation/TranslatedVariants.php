<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * @internal
 */
final readonly class TranslatedVariants
{
    /**
     * @param array<int, Types> $types
     * @param array<int, string|null> $locales the detected languages of the texts, when they were not known
     * @param array<int, TranslationFailedException> $failures
     */
    public function __construct(
        public array $types,
        public array $locales,
        public array $failures,
    ) {
    }
}
