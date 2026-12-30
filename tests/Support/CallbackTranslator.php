<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;

/**
 * Provider whose behaviour is a callback, for failure scenarios.
 */
final class CallbackTranslator implements TranslatorInterface
{
    public int $calls = 0;

    /**
     * @param Closure(list<string|Variable>): list<string|Variable> $translate
     */
    public function __construct(
        private readonly Closure $translate,
        private readonly bool|Exception $supports = true,
        private readonly string $detectedLocale = 'en',
    ) {
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        ++$this->calls;

        return new TranslationResult(array_map(
            fn (SourceText $text): Translated => new Translated(($this->translate)($text->pattern), $request->fromLocale ?? $this->detectedLocale),
            $request->texts,
        ));
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return $this->supports instanceof Exception ? throw $this->supports : $this->supports;
    }
}
