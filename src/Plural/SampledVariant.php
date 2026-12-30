<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Plural;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Number;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variable;

use function count;
use function in_array;
use function is_int;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * A variant of a plural form the message has not, written with a number of that form.
 *
 * A message in English has `one` and `other`; Russian needs `few` too ("3 товара", not "3 товаров"). The `few` slot
 * starts from the `other` variant: sent as it is, a provider would decline it as it does `other`. Sent with a number
 * of the form in place of the plural's number — "3 items in your cart" — it declines it for that number, and the
 * number in the translation becomes the plural's number again.
 *
 * Only a variant that shows the plural's number as a plain number (`#`, `{count}`, or `#` under an offset) can be
 * written so; a number of the form is chosen that the text does not hold already, and not 0 or 1, which providers
 * often write as words. A translation whose numbers are not found as they were sent is not taken: the slot keeps
 * the translation of the variant it comes from, as without this.
 */
final readonly class SampledVariant
{
    /**
     * @param array<int, ICUTypeInterface> $pieces sample => the piece that showed the plural's number
     * @param array<int, int> $counts sample => how many times it was written
     */
    private function __construct(
        public Types $types,
        private array $pieces,
        private array $counts,
    ) {
    }

    /**
     * The variant of a derived slot written with numbers of its forms, or null when it cannot be.
     */
    public static function of(Types $variant, string $slot, string $locale, PluralRules $rules = new PluralRules()): self|null
    {
        $parts = SlotKey::parts($slot);

        if ($parts === []) {
            return null;
        }

        $taken = self::numbersIn($variant);
        $types = $variant->types;
        $pieces = [];
        $counts = [];

        foreach ($parts as [$type, $name, $category]) {
            $sample = self::sample($rules->samples($locale, $type === 'selectordinal' ? 'selectordinal' : 'plural')[$category] ?? [], $taken);

            if ($sample === null) {
                return null;
            }

            $count = 0;

            foreach ($types as $index => $piece) {
                if (self::shows($piece, $name)) {
                    $pieces[$sample] = $piece;
                    $types[$index] = new Pattern((string) $sample);
                    ++$count;
                }
            }

            if ($count === 0) {
                return null; // the variant does not show this plural's number
            }

            $counts[$sample] = $count;
            $taken[] = $sample;
        }

        return new self((new Types($types))->normalize(), $pieces, $counts);
    }

    /**
     * Whether the text shows the number of the plural as a plain number.
     *
     * @param string $name the choice name of the plural, "guests offset:1" with an offset
     */
    public static function showsNumber(Types $variant, string $name): bool
    {
        foreach ($variant->types as $piece) {
            if (self::shows($piece, $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A piece that shows the number of the plural: `#` and `{count}` as a plain number, or `#` under
     * its offset (a plural with `other {#}` alone).
     */
    private static function shows(ICUTypeInterface $piece, string $name): bool
    {
        if ($piece instanceof Number) {
            return $piece->value === $name && (string) $piece->options === '';
        }

        if ($piece instanceof AbstractPluralSelect && $piece->getChoiceName() === $name) {
            $options = $piece->getOptions();
            $other = $options['other'] ?? null;

            // `#` under the plural is its own variable: printed as `{n}` alone, as `#` inside the plural
            return count($options) === 1 && $other !== null && count($other->types) === 1
                && $other->types[0] instanceof Variable && $other->types[0]->value === $piece->value;
        }

        return false;
    }

    /**
     * A sample of the form that providers write in digits and the text does not hold: not 0 or 1, if the form
     * has another.
     *
     * @param list<float|int> $samples
     * @param list<int> $taken
     */
    private static function sample(array $samples, array $taken): int|null
    {
        $integers = array_values(array_filter($samples, static fn (float|int $sample): bool => is_int($sample) && !in_array($sample, $taken, true)));
        $plain = array_values(array_filter($integers, static fn (int $sample): bool => $sample > 1));

        return $plain[0] ?? $integers[0] ?? null;
    }

    /**
     * @return list<int>
     */
    private static function numbersIn(Types $variant): array
    {
        $numbers = [];

        foreach ($variant->types as $type) {
            if (($type instanceof Pattern || $type instanceof Text) && preg_match_all('/\\d+/', $type->value, $matches) > 0) {
                array_push($numbers, ...array_map('intval', $matches[0]));
            }
        }

        return $numbers;
    }

    /**
     * The translation with the plural's numbers back in place of the samples, or null when the translation does not
     * hold each sample as many times as it was sent.
     */
    public function restore(Types $translated): Types|null
    {
        $found = array_fill_keys(array_keys($this->counts), 0);
        $result = [];

        foreach ($translated->types as $type) {
            if (!$type instanceof Pattern && !$type instanceof Text) {
                $result[] = $type;

                continue;
            }

            $parts = preg_split('/(?<![\\d.,])(\\d+)(?![\\d.,]\\d|\\d)/', $type->value, flags: PREG_SPLIT_DELIM_CAPTURE);

            foreach ($parts === false ? [$type->value] : $parts as $index => $part) {
                $number = (int) $part;

                if ($index % 2 === 1 && (string) $number === $part && isset($this->pieces[$number])) {
                    $result[] = $this->pieces[$number];
                    ++$found[$number];
                } elseif ($part !== '') {
                    $result[] = $type instanceof Text ? new Text($part) : new Pattern($part);
                }
            }
        }

        return $found === $this->counts ? (new Types($result))->normalize() : null;
    }
}
