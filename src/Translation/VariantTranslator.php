<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Services\IcuMessages;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;

/**
 * Translates one flat variant: plain text goes to the providers, every ICU argument
 * is replaced by a numbered placeholder that the providers must give back.
 *
 * @internal
 */
final readonly class VariantTranslator
{
    public function __construct(
        private ProviderChain $providers,
        private IcuMessages $icu,
    ) {
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function translate(Types $variant, string $fromLocale, string $toLocale, string|null $context): Types
    {
        [$pattern, $arguments] = $this->split($variant);

        return $this->join($this->providers->translate($pattern, $fromLocale, $toLocale, $context), $arguments);
    }

    /**
     * @return array{string, Types} detected source locale and the translation
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateWithDetect(Types $variant, string $toLocale, string|null $context): array
    {
        [$pattern, $arguments] = $this->split($variant);
        $translated = $this->providers->translateWithDetect($pattern, $toLocale, $context);

        return [$translated->locale, $this->join(array_values($translated->pattern), $arguments)];
    }

    /**
     * @return array{list<string|Variable>, array<int, ICUTypeInterface>}
     */
    private function split(Types $variant): array
    {
        $pattern = [];
        $arguments = [];
        $text = '';

        foreach ($variant->types as $type) {
            if ($type instanceof Pattern || $type instanceof Text) {
                $text .= $type->value;

                continue;
            }

            if ($text !== '') {
                $pattern[] = $text;
                $text = '';
            }

            $index = count($arguments);
            $arguments[$index] = $type;
            $pattern[] = new Variable($index);
        }

        if ($text !== '') {
            $pattern[] = $text;
        }

        return [$pattern, $arguments];
    }

    /**
     * @param list<string|Variable> $pattern placeholders are already checked by the provider chain
     * @param array<int, ICUTypeInterface> $arguments
     */
    private function join(array $pattern, array $arguments): Types
    {
        $result = [];

        foreach ($pattern as $item) {
            if ($item instanceof Variable) {
                $result[] = $arguments[$item->value];
            } else {
                array_push($result, ...$this->icu->parse($this->icu->quote($item))->types);
            }
        }

        return (new Types($result))->normalize();
    }
}
