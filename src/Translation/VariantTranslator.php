<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\MalformedMarkupException;
use EugeneErg\IcuI18nTranslator\Exceptions\PartiallyTranslatedException;
use EugeneErg\IcuI18nTranslator\Exceptions\PartiallyTranslatedPatternsException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Markup\MarkupCode;
use EugeneErg\IcuI18nTranslator\Services\IcuMessages;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function is_string;

/**
 * Translates one flat variant: plain text goes to the providers, every ICU argument
 * is replaced by a numbered placeholder that the providers must give back.
 *
 * In a text with markup every tag and code is a placeholder too: providers see the
 * words only, and a translation is taken when each piece of markup comes back once
 * and the elements still nest.
 *
 * @internal
 */
final readonly class VariantTranslator
{
    public function __construct(
        private ProviderChain $providers,
        private IcuMessages $icu,
        private MarkedText $marked = new MarkedText(),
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
     * @throws TranslatorExceptionInterface
     */
    public function translate(Types $variant, string $fromLocale, string $toLocale, string|null $context, Markup|null $markup = null): Types
    {
        return $this->translateMany([$variant], $fromLocale, $toLocale, $context, $markup)[0];
    }

    /**
     * Several variants in one go (one request for providers that support batches).
     *
     * @param list<Types> $variants
     *
     * @return list<Types> in the same order
     *
     * @throws PartiallyTranslatedException some variants translated, no provider translated the others
     * @throws TranslatorExceptionInterface
     */
    public function translateMany(array $variants, string $fromLocale, string $toLocale, string|null $context, Markup|null $markup = null): array
    {
        $patterns = [];
        $pieces = [];

        foreach ($variants as $variant) {
            [$pattern, $piece] = $this->split($variant, $markup);
            $patterns[] = $pattern;
            $pieces[] = $piece;
        }

        $result = [];
        $accept = static function (int $index, array $translated) use ($pieces): void {
            self::accept($translated, $pieces[$index]);
        };

        try {
            foreach ($this->providers->translateMany($patterns, $fromLocale, $toLocale, $context, $accept) as $index => $translated) {
                $result[] = $this->join($translated, $pieces[$index], $markup);
            }
        } catch (PartiallyTranslatedPatternsException $partial) {
            $joined = [];

            foreach ($partial->translated as $index => $translated) {
                $joined[$index] = $this->join($translated, $pieces[$index], $markup);
            }

            throw new PartiallyTranslatedException($joined, $partial->failure);
        }

        return $result;
    }

    /**
     * @return array{string, Types} detected source locale and the translation
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateWithDetect(Types $variant, string $toLocale, string|null $context): array
    {
        [$pattern, $pieces] = $this->split($variant, null);
        $translated = $this->providers->translateWithDetect($pattern, $toLocale, $context);

        return [$translated->locale, $this->join(array_values($translated->pattern), $pieces, null)];
    }

    /**
     * @return array{list<string|Variable>, array<int, ICUTypeInterface|MarkupCode>}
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

            if ($text !== '') {
                $pattern[] = $text;
                $text = '';
            }

            $index = count($pieces);
            $pieces[$index] = $segment;
            $pattern[] = new Variable($index);
        }

        if ($text !== '') {
            $pattern[] = $text;
        }

        return [$pattern, $pieces];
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
