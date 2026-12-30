<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Plural;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;

use function array_slice;
use function count;

/**
 * Keys of translation slots.
 *
 * A base key is the key of a variant of the original message ("1").
 * A derived key adds plural forms that the target language has and the message
 * does not: "1@plural:count=few" is the `few` form of `count` that would otherwise
 * use variant "1" (`other`). Several parts are possible: "1@plural:count=few@plural:pages=many". A plural with an offset
 * is named with it, "2@plural:guests offset:1=few": it chooses by another number than one without.
 */
final class SlotKey
{
    public const SEPARATOR = '@';

    public static function part(AbstractPluralSelect $plural, string $category): string
    {
        return $plural::getName() . ':' . $plural->getChoiceName() . '=' . $category;
    }

    /**
     * The argument of the plural a part is of: its name in the part has the offset too, "guests offset:1".
     */
    public static function argument(string $name): string
    {
        return (string) preg_replace('/ offset:-?\\d+\\z/', '', $name);
    }

    public static function base(string $key): string
    {
        return explode(self::SEPARATOR, $key, 2)[0];
    }

    public static function isDerived(string $key): bool
    {
        return str_contains($key, self::SEPARATOR);
    }

    /**
     * Parsed parts of a derived key: [type, choice name, category] each.
     *
     * @return list<array{string, string, string}>
     */
    public static function parts(string $key): array
    {
        $result = [];

        foreach (array_slice(explode(self::SEPARATOR, $key), 1) as $part) {
            if (preg_match('/\\A([a-z]+):(.+)=([a-z]+)\\z/', $part, $matches) === 1) {
                $result[] = [$matches[1], $matches[2], $matches[3]];
            }
        }

        return $result;
    }

    /**
     * Keys whose translation a slot uses, best first: the slot itself, then the slot
     * without some of its parts (fewer removed first, earlier parts kept first),
     * finally the base key.
     *
     * @return non-empty-list<string>
     */
    public static function fallbacks(string $key): array
    {
        $pieces = explode(self::SEPARATOR, $key);
        $base = array_shift($pieces);
        $total = count($pieces);
        $result = [];

        for ($keep = $total; $keep >= 0; --$keep) {
            foreach (self::combinations($total, $keep) as $positions) {
                $result[] = implode(self::SEPARATOR, [$base, ...array_map(static fn (int $i): string => $pieces[$i], $positions)]);
            }
        }

        return $result === [] ? [$key] : $result;
    }

    /**
     * Increasing index combinations of size $size out of $total, in lexicographic order.
     *
     * @return list<list<int>>
     */
    private static function combinations(int $total, int $size, int $start = 0): array
    {
        if ($size === 0) {
            return [[]];
        }

        $result = [];

        for ($i = $start; $i <= $total - $size; ++$i) {
            foreach (self::combinations($total, $size - 1, $i + 1) as $rest) {
                $result[] = [$i, ...$rest];
            }
        }

        return $result;
    }
}
