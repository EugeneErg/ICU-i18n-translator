<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * Texts to translate in one go, all from one language into one.
 */
final readonly class TranslationRequest
{
    /**
     * @param array<int, SourceText> $texts
     * @param string|null $fromLocale null when the language is not known: the provider detects it and gives it back
     *                                in Translated::$locale
     */
    public function __construct(
        public array $texts,
        public string $toLocale,
        public string|null $fromLocale = null,
    ) {
    }
}
