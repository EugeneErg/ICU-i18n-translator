<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\Markup\Markup;

/**
 * A format whose messages are XML text: inline elements and entities stay in the messages
 * (`Click <g id="1">here</g> &amp; go`) and are kept intact by translation. See Markup.
 *
 * The formatter gives such text in Message::$types and takes it back the same way; text
 * that is not markup is escaped (`&amp;`, `&lt;`).
 */
interface MarkupFormatterInterface extends FormatterInterface
{
    public function markup(): Markup;
}
