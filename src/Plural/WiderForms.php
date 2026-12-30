<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Plural;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function in_array;
use function is_int;
use function strlen;

/**
 * Variants written for one number, whose plural form has more numbers in another language.
 *
 * English `one` is the number 1 alone, so people write it without the number: `one {One item} other {# items}`.
 * Russian `one` is 1, 21, 31…: a translation of "One item" would say of 21 items that there is one. What fits all
 * the numbers of the form is the variant that shows the number, `other`, declined for that form: "21 items".
 */
final readonly class WiderForms
{
    public function __construct(
        private LocaleVariator $variator = new LocaleVariator(),
        private PluralRules $rules = new PluralRules(),
    ) {
    }

    /**
     * What to translate for a slot of the message instead of its variant: a slot taken from such a variant is taken
     * from the one that shows the number too.
     *
     * @param array<array-key, string> $wider the result of of()
     *
     * @return array{slot: string, variant: Types}|null
     */
    public static function like(array $wider, Cases $cases, string $slot): array|null
    {
        $base = SlotKey::base($slot);

        if (!isset($wider[$base])) {
            return null;
        }

        return ['slot' => $wider[$base] . substr($slot, strlen($base)), 'variant' => $cases->types[SlotKey::base($wider[$base])]];
    }

    /**
     * What to translate instead of such variants: by key of the variant, the slot of the same form taken from the
     * variant that shows the number ("1@plural:count=one").
     *
     * @return array<array-key, string>
     */
    public function of(Cases $cases, string $from, string $to): array
    {
        $plurals = $this->plurals($cases->variator);

        if ($plurals === [] || $from === $to) {
            return [];
        }

        $paths = $this->variator->paths($cases->variator);
        $result = [];

        foreach ($paths as $key => $path) {
            $like = $path;
            $parts = '';

            foreach ($plurals as $dimension => $plural) {
                $category = $path[$dimension] ?? AbstractSelect::OTHER;

                if (
                    $category !== AbstractSelect::OTHER
                    && !SampledVariant::showsNumber($cases->types[$key], $plural->getChoiceName())
                    && $this->isWider($plural, $category, $from, $to)
                ) {
                    $like[$dimension] = AbstractSelect::OTHER;
                    $parts .= SlotKey::SEPARATOR . SlotKey::part($plural, $category);
                }
            }

            $base = $parts === '' ? false : array_search($like, $paths, true);

            if ($base !== false) {
                $result[$key] = $base . $parts;
            }
        }

        return $result;
    }

    /**
     * Whether the form is one number in the language of the message and has others in the language of the
     * translation, besides the exact ones (`=0`) the message has a text for.
     */
    private function isWider(AbstractPluralSelect $plural, string $category, string $from, string $to): bool
    {
        $type = $plural::getName() === 'selectordinal' ? 'selectordinal' : 'plural';
        $own = $this->rules->samples($from, $type)[$category] ?? [];

        if (count($own) !== 1) {
            return false;
        }

        foreach ($this->rules->samples($to, $type)[$category] ?? [] as $sample) {
            if (is_int($sample) && !in_array($sample, $own, true) && !isset($plural->numbers[(string) ($sample + $plural->offset)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The plurals of a variator by dimension.
     *
     * @return array<string, AbstractPluralSelect>
     */
    private function plurals(Types $variator): array
    {
        $result = [];

        foreach ($variator->getSelectors() as $selector) {
            if ($selector instanceof AbstractPluralSelect) {
                $result[$selector->getDimension()] ??= $selector;
            }
        }

        return $result;
    }
}
