<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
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

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        return new TranslationResult(array_map(function (SourceText $text) use ($request): Translated {
            $this->requests[] = implode('', array_map(
                static fn (string|Variable $item): string => is_string($item) ? $item : '{' . $item->value . '}',
                $text->pattern,
            ));

            return new Translated(array_map(
                fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item,
                $text->pattern,
            ), $request->fromLocale ?? 'en');
        }, $request->texts));
    }
}
