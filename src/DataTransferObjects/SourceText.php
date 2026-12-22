<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * One text to translate: words, and a numbered Variable in place of everything a provider must not touch.
 *
 * The rest is what is known of it, for providers that can use it: where it is used ($context), what its file
 * explains ($note) and its names in the file ($keys, "menu.open"), see SourceMessage; and the terms of the project's
 * glossary that it has ($terms), to be translated so, in the form the sentence needs.
 */
final readonly class SourceText
{
    /**
     * @param list<string|Variable> $pattern
     * @param list<string> $keys
     * @param array<array-key, string> $terms term => its translation
     */
    public function __construct(
        public array $pattern,
        public string|null $context = null,
        public string|null $note = null,
        public array $keys = [],
        public array $terms = [],
    ) {
    }
}
