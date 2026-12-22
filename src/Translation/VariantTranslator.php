<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\MalformedMarkupException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Markup\MarkupCode;
use EugeneErg\IcuI18nTranslator\Services\IcuMessages;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function is_string;

/**
 * Translates flat variants: plain text goes to the providers, every ICU argument
 * is replaced by a numbered placeholder that the providers must give back.
 *
 * In a text with markup every tag and code is a placeholder too: providers see the
 * words only, and a translation is taken when each piece of markup comes back once
 * and the elements still nest. So is every name of the glossary, for no provider to change it.
 *
 * @internal
 */
final readonly class VariantTranslator
{
    public function __construct(
        private ProviderChain $providers,
        private IcuMessages $icu,
        private MarkedText $marked = new MarkedText(),
        private Glossary $glossary = new Glossary(),
    ) {
    }

    /**
     * Each piece of markup comes back once, and the elements nest.
     *
     * @param list<string|Variable> $translated
     * @param array<int, ICUTypeInterface|MarkupCode> $pieces
     *
     * @throws MalformedMarkupException
     */
    private static function accept(array $translated, array $pieces): void
    {
        $codes = [];
        $seen = [];

        foreach ($translated as $item) {
            if ($item instanceof Variable && $pieces[$item->value] instanceof MarkupCode) {
                if (isset($seen[$item->value])) {
                    throw new MalformedMarkupException('The translation repeats a piece of markup.');
                }

                $seen[$item->value] = true;
                $codes[] = $pieces[$item->value];
            }
        }

        if (!MarkedText::nests($codes)) {
            throw new MalformedMarkupException('The translation breaks the nesting of the markup.');
        }
    }

    /**
     * @return list<ICUTypeInterface|string>
     */
    private static function plain(Types $variant): array
    {
        $result = [];

        foreach ($variant->types as $type) {
            $result[] = $type instanceof Pattern || $type instanceof Text ? $type->value : $type;
        }

        return $result;
    }

    /**
     * @param array<int, SourceVariant> $variants
     * @param string|null $fromLocale null: the providers detect it
     *
     * @return TranslatedVariants by the numbers of $variants
     *
     * @throws TranslatorExceptionInterface
     */
    public function translate(array $variants, string|null $fromLocale, string $toLocale, Markup|null $markup = null): TranslatedVariants
    {
        $texts = [];
        $pieces = [];

        foreach ($variants as $index => $variant) {
            [$pattern, $pieces[$index]] = $this->split($variant->types, $markup);
            $texts[$index] = new SourceText($pattern, $variant->context, $variant->note, $variant->keys, $this->terms($pattern, $toLocale));
        }

        $result = $this->providers->translate(
            new TranslationRequest($texts, $toLocale, $fromLocale),
            static function (int $index, Translated $translated) use ($pieces): void {
                self::accept($translated->pattern, $pieces[$index]);
            },
        );
        $types = [];

        foreach ($result->translated as $index => $translated) {
            $types[$index] = $this->join($translated->pattern, $pieces[$index], $markup);
        }

        return new TranslatedVariants(
            $types,
            array_map(static fn (Translated $translated): string|null => $translated->locale, $result->translated),
            array_map(TranslationFailedException::ofProviders(...), $result->failures),
        );
    }

    /**
     * @return array{list<string|Variable>, list<ICUTypeInterface|MarkupCode>}
     *
     * @throws TranslatorExceptionInterface
     */
    private function split(Types $variant, Markup|null $markup): array
    {
        $segments = $markup === null ? self::plain($variant) : $this->marked->segments($variant, $markup);
        $pattern = [];
        $pieces = [];
        $text = '';

        foreach ($segments as $segment) {
            if (is_string($segment)) {
                $text .= $segment;

                continue;
            }

            $this->words($text, $markup, $pattern, $pieces);
            $text = '';
            $pattern[] = new Variable(count($pieces));
            $pieces[] = $segment;
        }

        $this->words($text, $markup, $pattern, $pieces);

        return [$pattern, $pieces];
    }

    /**
     * Adds a text to the pattern, the names of the glossary in it as placeholders.
     *
     * @param list<string|Variable> $pattern
     * @param list<ICUTypeInterface|MarkupCode> $pieces
     */
    private function words(string $text, Markup|null $markup, array &$pattern, array &$pieces): void
    {
        foreach ($this->glossary->split($text) as $index => $part) {
            if ($index % 2 === 1) {
                $pattern[] = new Variable(count($pieces));
                $pieces[] = new Pattern($markup === null ? $part : MarkedText::escape($part));
            } elseif ($part !== '') {
                $pattern[] = $part;
            }
        }
    }

    /**
     * @param list<string|Variable> $pattern
     *
     * @return array<array-key, string>
     */
    private function terms(array $pattern, string $locale): array
    {
        return $this->glossary->termsIn(
            implode('', array_map(static fn (string|Variable $part): string => $part instanceof Variable ? "\n" : $part, $pattern)),
            $locale,
        );
    }

    /**
     * @param list<string|Variable> $pattern placeholders are already checked by the provider chain
     * @param array<int, ICUTypeInterface|MarkupCode> $pieces
     */
    private function join(array $pattern, array $pieces, Markup|null $markup): Types
    {
        $result = [];

        foreach ($pattern as $item) {
            if (!$item instanceof Variable) {
                $words = $markup === null ? $item : MarkedText::escape($item);
                array_push($result, ...$this->icu->parse($this->icu->quote($words))->types);

                continue;
            }

            $piece = $pieces[$item->value];
            array_push($result, ...($piece instanceof MarkupCode ? $piece->types : [$piece]));
        }

        return (new Types($result))->normalize();
    }
}
