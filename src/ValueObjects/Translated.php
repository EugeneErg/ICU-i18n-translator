<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\ValueObjects;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;

/**
 * A translated text: words, and the placeholders of the source, each of which must come back.
 */
final readonly class Translated
{
    /**
     * @param list<string|Variable> $pattern
     * @param string|null $locale the language the provider found the text to be in, when the request did not name it
     */
    public function __construct(
        public array $pattern,
        public string|null $locale = null,
    ) {
    }
}
