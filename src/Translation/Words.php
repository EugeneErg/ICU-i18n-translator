<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Exceptions\MalformedMarkupException;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function is_string;

/**
 * The words of a variant alone, for looking up a glossary: arguments and markup are line ends, so that no word goes on
 * through them.
 *
 * @internal
 */
final readonly class Words
{
    public function __construct(private MarkedText $marked = new MarkedText())
    {
    }

    /**
     * @throws MalformedMarkupException
     */
    public function of(Types $variant, Markup|null $markup = null): string
    {
        $words = '';

        foreach ($markup === null ? $variant->types : $this->marked->segments($variant, $markup) as $piece) {
            $words .= match (true) {
                is_string($piece) => $piece,
                $piece instanceof Pattern, $piece instanceof Text => $piece->value,
                default => "\n",
            };
        }

        return $words;
    }

    /**
     * @param array<array-key, Types> $variants
     *
     * @throws MalformedMarkupException
     */
    public function ofAll(array $variants, Markup|null $markup = null): string
    {
        return implode("\n", array_map(fn (Types $variant): string => $this->of($variant, $markup), $variants));
    }
}
