<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Plural;

use EugeneErg\ICUMessageFormatParser\Assembler\VariatorLeaves;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractPluralSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function in_array;
use function is_int;

/**
 * Adapts the variator of a message to the plural rules of a target language.
 *
 * A plural that lacks a category of the target language gets that category as a
 * copy of its `other` branch whose leaves are derived slot keys ("1@plural:count=few").
 * Nothing is invented: an unfilled derived slot uses the translation of its base
 * variant, so the formatted text stays the same until somebody fills the slot.
 */
final readonly class LocaleVariator
{
    public function __construct(
        private PluralRules $rules = new PluralRules(),
        private VariatorLeaves $leaves = new VariatorLeaves(),
    ) {
    }

    public function forLocale(Types $variator, string $locale): Types
    {
        return $variator->map(fn (ICUTypeInterface $type): ICUTypeInterface => $this->node($type, $locale));
    }

    /**
     * Slot keys of a variator in the order they are reached.
     *
     * @return list<string>
     */
    public function keys(Types $variator): array
    {
        return array_map('strval', array_keys($this->paths($variator)));
    }

    /**
     * Selector choices leading to every slot: slot key => [dimension ("plural|count") => option].
     * Numeric slot keys become int keys of the array.
     *
     * @return array<array-key, array<string, string>>
     */
    public function paths(Types $variator): array
    {
        $result = [];

        foreach ($this->leaves->collect(new Cases([], $variator)) as $leaf) {
            $result[$leaf['key']] = $leaf['path'];
        }

        return $result;
    }

    private function node(ICUTypeInterface $type, string $locale): ICUTypeInterface
    {
        if (!$type instanceof AbstractSelect) {
            return $type;
        }

        $options = $type->getOptions();

        if ($type instanceof AbstractPluralSelect) {
            foreach ($this->missingCategories($type, $locale) as $category) {
                $part = SlotKey::part($type, $category);
                $options[$category] = $options[AbstractSelect::OTHER]->mapDeep(
                    static fn (ICUTypeInterface $leaf): ICUTypeInterface => $leaf instanceof Pattern
                        ? new Pattern($leaf->value . SlotKey::SEPARATOR . $part)
                        : $leaf,
                );
            }
        }

        return $type->withOptions(array_map(fn (Types $option): Types => $this->forLocale($option, $locale), $options));
    }

    /**
     * Categories of the language that the plural would route to `other`.
     * A category is skipped when exact `=N` options catch all its samples.
     *
     * @return list<string>
     */
    private function missingCategories(AbstractPluralSelect $plural, string $locale): array
    {
        $type = $plural::getName() === 'selectordinal' ? 'selectordinal' : 'plural';
        $present = array_map('strval', array_keys($plural->getOptions()));
        $result = [];

        foreach ($this->rules->samples($locale, $type) as $category => $samples) {
            if ($category === AbstractSelect::OTHER || in_array($category, $present, true)) {
                continue;
            }

            foreach ($samples as $sample) {
                if (!is_int($sample) || !isset($plural->numbers[(string) ($sample + $plural->offset)])) {
                    $result[] = $category;

                    break;
                }
            }
        }

        return $result;
    }
}
