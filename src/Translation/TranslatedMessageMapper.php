<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\AbstractSelect;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Variant;
use EugeneErg\ICUMessageFormatParser\Parser;

use function count;
use function in_array;
use function is_string;

/**
 * Splits a ready translation of a whole message into the slots of the original
 * message for the language of the translation.
 *
 * A slot takes the translated variant whose selector choices lead to it: `few`
 * of the translation fills the `few` form slot, its `other` fills `other`, an
 * option the translation does not have falls into its `other`. A plural form slot
 * is filled only when the translation has that form explicitly, so nothing is
 * marked as reviewed that the translator did not write.
 *
 * @internal
 */
final readonly class TranslatedMessageMapper
{
    public function __construct(
        private Parser $parser,
        private LocaleVariator $localeVariator,
    ) {
    }

    /**
     * The arguments of the translation that the message has not: nobody gives them, and "{nmae}" is shown as it is.
     *
     * @return list<string>
     */
    public static function unknownArguments(Types $original, Types $translation): array
    {
        $selectors = array_map(static fn (AbstractSelect $selector): string => $selector->value, array_values($original->getSelectors()));

        return array_values(array_diff($translation->getAllVariables(), $original->getAllVariables(), $selectors));
    }

    /**
     * @param array<string, string> $path dimension => option
     */
    private static function leadsTo(Variant $variant, array $path): bool
    {
        foreach ($variant->cases as $type => $choices) {
            foreach ($choices as $variable => $choice) {
                $option = $path[$type . '|' . $variable] ?? null;

                if ($option === null) {
                    return false; // the translation selects on something the message does not
                }

                $matches = is_string($choice)
                    ? $choice === $option
                    : $option === 'other' || !in_array($option, $choice ?? [], true);

                if (!$matches) {
                    return false;
                }
            }
        }

        return true;
    }

    private static function hasForms(Variant $variant, string $slot): bool
    {
        foreach (SlotKey::parts($slot) as [$type, $variable, $category]) {
            if (($variant->cases[$type][$variable] ?? null) !== $category) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<array-key, Types>|string slot key (numeric ones as int) => translated variant, or why the translation does not fit
     */
    public function map(Types $original, Types $translation, string $locale): array|string
    {
        $unknown = self::unknownArguments($original, $translation);

        if ($unknown !== []) {
            return 'unknown arguments: ' . implode(', ', $unknown);
        }

        $variator = $this->localeVariator->forLocale($this->parser->typesToCases($original)->variator, $locale);
        $variants = $translation->getAllVariants();
        $result = [];

        foreach ($this->localeVariator->paths($variator) as $slot => $path) {
            $slot = (string) $slot;
            $matches = array_values(array_filter($variants, static fn (Variant $variant): bool => self::leadsTo($variant, $path)));

            if (count($matches) !== 1) {
                return 'the selectors of the translation differ from the message';
            }

            if (SlotKey::isDerived($slot) && !self::hasForms($matches[0], $slot)) {
                continue; // the translation has no own text for this plural form
            }

            $result[$slot] = $matches[0]->types;
        }

        return $result;
    }
}
