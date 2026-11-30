<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Plural;

use MessageFormatter;

use function count;

/**
 * CLDR plural categories of a locale (from php-intl) with sample numbers of each.
 *
 * Samples are the values that `#` shows (value − offset), found by trying integers
 * up to 1000, powers of ten (French and Spanish `many` starts at a million) and
 * fractions (Russian `other` holds only fractions).
 */
final class PluralRules
{
    public const CATEGORIES = ['zero', 'one', 'two', 'few', 'many', 'other'];

    private const SAMPLES_PER_CATEGORY = 5;

    /**
     * @var array<string, array<string, non-empty-list<float|int>>>
     */
    private array $cache = [];

    /**
     * @return list<float|int>
     */
    private static function candidates(): array
    {
        $numbers = range(0, 1000);

        foreach ([10_000, 100_000, 1_000_000, 2_000_000, 10_000_000, 1_000_000_000] as $large) {
            $numbers[] = $large;
        }

        return [...$numbers, 0.1, 0.5, 1.5, 2.5, 10.5];
    }

    /**
     * @param 'plural'|'selectordinal' $type
     *
     * @return array<string, non-empty-list<float|int>> category => sample numbers
     */
    public function samples(string $locale, string $type = 'plural'): array
    {
        return $this->cache[$type . '|' . $locale] ??= $this->compute($locale, $type);
    }

    /**
     * @param 'plural'|'selectordinal' $type
     *
     * @return array<string, non-empty-list<float|int>>
     */
    private function compute(string $locale, string $type): array
    {
        $options = implode(' ', array_map(static fn (string $category): string => $category . ' {' . $category . '}', self::CATEGORIES));
        $formatter = new MessageFormatter($locale, '{n, ' . $type . ', ' . $options . '}');
        $result = [];

        foreach (self::candidates() as $number) {
            $category = $formatter->format(['n' => $number]);

            if ($category === false || count($result[$category] ?? []) >= self::SAMPLES_PER_CATEGORY) {
                continue;
            }

            $result[$category][] = $number;
        }

        return $result;
    }
}
