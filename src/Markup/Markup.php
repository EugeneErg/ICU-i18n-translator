<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

use function in_array;

/**
 * XML inline markup in the text of messages: elements (`<b>`, `<g id="1">`), entities
 * (`&amp;`), comments and CDATA (whose content is words). A format whose texts are XML says so with it
 * (MarkupFormatterInterface), and the translator then keeps the markup intact:
 *
 * - providers of texts see only the words: every tag is a placeholder they must give back,
 *   like an ICU argument, and the tags must still nest the same way;
 * - a translation of a whole message or an imported one is stored only when its markup is
 *   that of the message: the same tags, well formed.
 *
 * An element named in $codes is a code as a whole, its content included: it is not text to
 * translate (XLIFF `<ph>`, Android `<xliff:g>`).
 */
final readonly class Markup
{
    /**
     * @param list<string> $codes names of elements that are codes as a whole, as written in the text
     */
    public function __construct(public array $codes = [])
    {
    }

    public function isCode(string $element): bool
    {
        return in_array($element, $this->codes, true);
    }
}
