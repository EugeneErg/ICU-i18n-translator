<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Testing\DictionaryTranslator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;

/**
 * A provider over a dictionary that remembers the texts of its last request as they came.
 */
final class RecordingTranslator implements TranslatorInterface
{
    /**
     * @var array<int, SourceText>
     */
    public array $texts = [];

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
        $this->texts = $request->texts;

        return (new DictionaryTranslator($this->dictionary))->translate($request);
    }
}
