<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

use function is_string;

/**
 * Deterministic "machine translation": replaces known phrases, counts the calls.
 */
final class DictionaryTranslator implements TranslatorInterface
{
    /**
     * @var list<string> texts sent for translation, variables shown as {n}
     */
    public array $requests = [];

    /**
     * @param array<string, string> $dictionary
     */
    public function __construct(private readonly array $dictionary)
    {
    }

    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $this->requests[] = implode('', array_map(
            static fn (string|Variable $item): string => is_string($item) ? $item : '{' . $item->value . '}',
            $pattern,
        ));

        return array_map(
            fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item,
            $pattern,
        );
    }

    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        return new Translated('en', $this->translate($pattern, 'en', $toLocale, $context));
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }
}
