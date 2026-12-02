<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;

/**
 * A piece of markup of a variant: a tag, or a code with its content. An ICU argument may
 * stand inside it (`<a href="{url}">`), so it is kept as ICU types.
 *
 * @internal
 */
final readonly class MarkupCode
{
    /**
     * @param list<ICUTypeInterface> $types
     * @param string $name the element of an Open or Close piece
     */
    public function __construct(
        public MarkupTokenKind $kind,
        public array $types,
        public string $name = '',
    ) {
    }
}
