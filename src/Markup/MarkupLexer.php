<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Markup;

use EugeneErg\IcuI18nTranslator\Exceptions\MalformedMarkupException;

use function array_pop;
use function end;
use function hexdec;
use function mb_chr;
use function preg_match;
use function strcspn;
use function strlen;
use function strpos;
use function substr;

/**
 * Splits XML text into words and markup, checking that it is well formed.
 *
 * @internal
 */
final readonly class MarkupLexer
{
    private const NAME = '[A-Za-z_][A-Za-z0-9_.:-]*';

    private const ENTITIES = ['amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'"];

    /**
     * A character XML allows in text.
     */
    private static function isChar(int $code): bool
    {
        return $code === 0x9 || $code === 0xA || $code === 0xD
            || ($code >= 0x20 && $code <= 0xD7FF)
            || ($code >= 0xE000 && $code <= 0xFFFD)
            || ($code >= 0x10000 && $code <= 0x10FFFF);
    }

    /**
     * @param list<MarkupToken> $tokens
     *
     * @return list<MarkupToken>
     */
    private static function coded(array $tokens, Markup $markup): array
    {
        $result = [];
        $code = null;
        $depth = 0;

        foreach ($tokens as $token) {
            if ($code === null) {
                if ($token->kind === MarkupTokenKind::Open && $markup->isCode($token->name)) {
                    $code = $token;
                    $depth = 1;
                } else {
                    $result[] = $token;
                }

                continue;
            }

            $raw = $code->raw . $token->raw;

            if ($token->name === $code->name) {
                $depth += match ($token->kind) {
                    MarkupTokenKind::Open => 1,
                    MarkupTokenKind::Close => -1,
                    default => 0,
                };
            }

            if ($depth === 0) {
                $result[] = new MarkupToken(MarkupTokenKind::Code, $raw);
                $code = null;
            } else {
                $code = new MarkupToken(MarkupTokenKind::Open, $raw, name: $code->name);
            }
        }

        return $result;
    }

    /**
     * @param list<MarkupToken> $tokens
     *
     * @return list<MarkupToken>
     */
    private static function merged(array $tokens): array
    {
        $result = [];
        $words = null;

        foreach ($tokens as $token) {
            if ($token->kind === MarkupTokenKind::Text) {
                $words = $words === null ? $token : new MarkupToken(MarkupTokenKind::Text, $words->raw . $token->raw, $words->text . $token->text);

                continue;
            }

            if ($words !== null) {
                $result[] = $words;
                $words = null;
            }

            $result[] = $token;
        }

        if ($words !== null) {
            $result[] = $words;
        }

        return $result;
    }

    /**
     * Text tokens are merged, so words never stand next to words; an element of
     * $markup->codes becomes one Code token with its content.
     *
     * @return list<MarkupToken>
     *
     * @throws MalformedMarkupException
     */
    public function tokens(string $text, Markup $markup): array
    {
        $tokens = [];
        $open = [];
        $length = strlen($text);
        $position = 0;

        while ($position < $length) {
            $plain = strcspn($text, '<&', $position);

            if ($plain > 0) {
                $words = substr($text, $position, $plain);
                $tokens[] = new MarkupToken(MarkupTokenKind::Text, $words, $words);
                $position += $plain;

                continue;
            }

            [$token, $position] = $text[$position] === '&'
                ? $this->entity($text, $position)
                : $this->tag($text, $position);

            if ($token->kind === MarkupTokenKind::Open) {
                $open[] = $token->name;
            } elseif ($token->kind === MarkupTokenKind::Close && array_pop($open) !== $token->name) {
                throw new MalformedMarkupException('The end tag </' . $token->name . '> does not close the open element.');
            }

            $tokens[] = $token;
        }

        if ($open !== []) {
            throw new MalformedMarkupException('The element <' . end($open) . '> is not closed.');
        }

        return self::merged(self::coded($tokens, $markup));
    }

    /**
     * @return array{MarkupToken, int} the token and the position after it
     *
     * @throws MalformedMarkupException
     */
    private function entity(string $text, int $position): array
    {
        if (preg_match('/\\G&(?:(' . self::NAME . ')|#([0-9]{1,7})|#x([0-9A-Fa-f]{1,6}));/', $text, $match, 0, $position) !== 1) {
            throw new MalformedMarkupException('A bare "&" at byte ' . $position . ': write it as &amp;.');
        }

        $raw = $match[0];
        $next = $position + strlen($raw);

        if ($match[1] !== '') {
            $char = self::ENTITIES[$match[1]] ?? null;

            // an entity the format defines itself is kept as it is
            return [$char === null ? new MarkupToken(MarkupTokenKind::Code, $raw) : new MarkupToken(MarkupTokenKind::Text, $raw, $char), $next];
        }

        $code = $match[2] !== '' ? (int) $match[2] : (int) hexdec($match[3]);

        if (!self::isChar($code)) {
            throw new MalformedMarkupException('The character reference ' . $raw . ' is not a character of XML.');
        }

        return [new MarkupToken(MarkupTokenKind::Text, $raw, mb_chr($code, 'UTF-8')), $next];
    }

    /**
     * @return array{MarkupToken, int} the token and the position after it
     *
     * @throws MalformedMarkupException
     */
    private function tag(string $text, int $position): array
    {
        foreach (['<!--' => '-->', '<![CDATA[' => ']]>', '<?' => '?>'] as $start => $end) {
            if (substr($text, $position, strlen($start)) === $start) {
                $close = strpos($text, $end, $position + strlen($start));

                if ($close === false) {
                    throw new MalformedMarkupException($start . ' at byte ' . $position . ' is not closed with ' . $end . '.');
                }

                $next = $close + strlen($end);
                $raw = substr($text, $position, $next - $position);

                // CDATA is character data: words written without escapes
                return [$start === '<![CDATA['
                    ? new MarkupToken(MarkupTokenKind::Text, $raw, substr($raw, strlen($start), -strlen($end)))
                    : new MarkupToken(MarkupTokenKind::Code, $raw), $next];
            }
        }

        if (preg_match('/\\G<\\/(' . self::NAME . ')\\s*>/', $text, $match, 0, $position) === 1) {
            return [new MarkupToken(MarkupTokenKind::Close, $match[0], name: $match[1]), $position + strlen($match[0])];
        }

        $attribute = '\\s+' . self::NAME . '\\s*=\\s*(?:"[^"<]*"|\'[^\'<]*\')';

        if (preg_match('/\\G<(' . self::NAME . ')(?:' . $attribute . ')*\\s*(\\/?)>/', $text, $match, 0, $position) === 1) {
            $kind = $match[2] === '/' ? MarkupTokenKind::Code : MarkupTokenKind::Open;

            return [new MarkupToken($kind, $match[0], name: $kind === MarkupTokenKind::Open ? $match[1] : ''), $position + strlen($match[0])];
        }

        throw new MalformedMarkupException('A bare "<" at byte ' . $position . ': write it as &lt;.');
    }
}
