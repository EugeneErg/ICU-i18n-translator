<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

/**
 * @internal
 */
enum MarkupTokenKind
{
    /**
     * words, entities resolved.
     */
    case Text;

    /**
     * a start tag.
     */
    case Open;

    /**
     * an end tag.
     */
    case Close;

    /**
     * what is not translated as a whole: an empty element, a code element with its content, an entity of the format, a comment, a processing instruction.
     */
    case Code;
}
