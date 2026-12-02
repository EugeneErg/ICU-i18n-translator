<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

/**
 * @internal
 */
final readonly class MarkupToken
{
    /**
     * @param string $raw as written in the text
     * @param string $text the words of a Text token, entities resolved; empty for the others
     * @param string $name the element of an Open or Close token
     */
    public function __construct(
        public MarkupTokenKind $kind,
        public string $raw,
        public string $text = '',
        public string $name = '',
    ) {
    }
}
