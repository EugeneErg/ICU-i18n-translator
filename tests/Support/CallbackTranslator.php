<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

/**
 * Provider whose behaviour is a callback, for failure scenarios.
 */
final class CallbackTranslator implements TranslatorInterface
{
    public int $calls = 0;

    /**
     * @param Closure(array<string|Variable>): array<string|Variable> $translate
     */
    public function __construct(
        private readonly Closure $translate,
        private readonly bool $supports = true,
        private readonly string $detectedLocale = 'en',
    ) {
    }

    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        ++$this->calls;

        return ($this->translate)($pattern);
    }

    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        return new Translated($this->detectedLocale, $this->translate($pattern, $this->detectedLocale, $toLocale, $context));
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return $this->supports;
    }
}
