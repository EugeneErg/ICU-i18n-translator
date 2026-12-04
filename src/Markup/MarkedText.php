<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

use EugeneErg\IcuI18nTranslator\Exceptions\MalformedMarkupException;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;

use function array_count_values;
use function array_map;
use function array_merge;
use function array_pop;
use function array_values;
use function count;
use function implode;
use function ksort;
use function preg_split;
use function str_contains;
use function str_replace;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * The markup of flat message variants: what of a variant is words and what is markup,
 * and whether a translation kept the markup of its source.
 *
 * ICU arguments are carried through the XML as "\0<n>\0", which XML text cannot
 * contain, so an argument may stand in a text or inside a tag.
 *
 * @internal
 */
final readonly class MarkedText
{
    public function __construct(private MarkupLexer $lexer = new MarkupLexer(), private Parser $icu = new Parser())
    {
    }

    /**
     * Escapes words for XML text.
     */
    public static function escape(string $words): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $words);
    }

    /**
     * Whether the pieces open and close elements in a nesting order.
     *
     * @param list<MarkupCode> $codes
     */
    public static function nests(array $codes): bool
    {
        $open = [];

        foreach ($codes as $code) {
            if ($code->kind === MarkupTokenKind::Open) {
                $open[] = $code->name;
            } elseif ($code->kind === MarkupTokenKind::Close && array_pop($open) !== $code->name) {
                return false;
            }
        }

        return $open === [];
    }

    /**
     * @return array{string, list<ICUTypeInterface>} the variant as XML and its arguments
     *
     * @throws MalformedMarkupException
     */
    private static function flatten(Types $variant): array
    {
        $xml = '';
        $arguments = [];

        foreach ($variant->types as $type) {
            if ($type instanceof Pattern || $type instanceof Text) {
                if (str_contains($type->value, "\0")) {
                    throw new MalformedMarkupException('XML text cannot contain the NUL character.');
                }

                $xml .= $type->value;

                continue;
            }

            $xml .= "\0" . count($arguments) . "\0";
            $arguments[] = $type;
        }

        return [$xml, $arguments];
    }

    /**
     * @param list<ICUTypeInterface> $arguments
     *
     * @return list<ICUTypeInterface|string> words and the arguments among them
     */
    private static function restore(string $xml, array $arguments): array
    {
        $result = [];
        $parts = preg_split('/\\0(\\d+)\\0/', $xml, -1, PREG_SPLIT_DELIM_CAPTURE);

        foreach ($parts === false ? [$xml] : $parts as $index => $part) {
            if ($index % 2 === 1) {
                $result[] = $arguments[(int) $part];
            } elseif ($part !== '') {
                $result[] = $part;
            }
        }

        return $result;
    }

    /**
     * Whether a whole message reads as well-formed markup: the tags of a variant must not
     * be cut by a selector (`<b>{n, plural, one {#</b> file} …}` is not XML).
     */
    public function wellFormed(Types $message, Markup $markup): bool
    {
        return $this->malformation($message, $markup) === null;
    }

    /**
     * Why a whole message does not read as well-formed markup, or null when it does.
     */
    public function malformation(Types $message, Markup $markup): string|null
    {
        try {
            $this->lexer->tokens((string) $message, $markup);
        } catch (MalformedMarkupException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * The variant as words (entities resolved), ICU arguments and pieces of markup, in order.
     *
     * @return list<ICUTypeInterface|MarkupCode|string>
     *
     * @throws MalformedMarkupException
     */
    public function segments(Types $variant, Markup $markup): array
    {
        [$xml, $arguments] = self::flatten($variant);
        $result = [];

        foreach ($this->lexer->tokens($xml, $markup) as $token) {
            if ($token->kind === MarkupTokenKind::Text) {
                foreach (self::restore($token->text, $arguments) as $part) {
                    $result[] = $part;
                }

                continue;
            }

            $types = array_map(
                // a literal is quoted as ICU reads it: "{0}" in a code stays a text, not an argument
                fn (ICUTypeInterface|string $part): array => $part instanceof ICUTypeInterface ? [$part] : $this->icu->parse($this->icu->quote($part))->types,
                self::restore($token->raw, $arguments),
            );
            $types = array_values(array_merge(...$types));
            $result[] = new MarkupCode($token->kind, $types, $token->name);
        }

        return $result;
    }

    /**
     * Why $translation does not keep the markup of $source, or null when it does: the
     * translation must be well formed and have the same tags and codes, in any order
     * that nests.
     */
    public function difference(Types $source, Types $translation, Markup $markup): string|null
    {
        try {
            $expected = $this->codes($source, $markup);
        } catch (MalformedMarkupException $exception) {
            return 'the message is not well-formed markup: ' . $exception->getMessage();
        }

        try {
            $actual = $this->codes($translation, $markup);
        } catch (MalformedMarkupException $exception) {
            return 'the translation is not well-formed markup: ' . $exception->getMessage();
        }

        if ($expected !== $actual) {
            return 'the markup of the translation differs from the message: expected ['
                . implode(', ', array_keys($expected)) . '], got [' . implode(', ', array_keys($actual)) . ']';
        }

        return null;
    }

    /**
     * @return array<string, int> each piece of markup as written, with its arguments, and how often it stands
     *
     * @throws MalformedMarkupException
     */
    private function codes(Types $variant, Markup $markup): array
    {
        $codes = [];

        foreach ($this->segments($variant, $markup) as $segment) {
            if ($segment instanceof MarkupCode) {
                $codes[] = implode('', array_map(
                    static fn (ICUTypeInterface $type): string => $type instanceof Pattern || $type instanceof Text ? $type->value : (string) $type,
                    $segment->types,
                ));
            }
        }

        $counted = array_count_values($codes);
        ksort($counted);

        return $counted;
    }
}
