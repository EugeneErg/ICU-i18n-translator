<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

use function is_string;

/**
 * Dictionary provider with batches; $spoil can damage the result of a batch.
 */
final class BatchDictionaryTranslator implements BatchTranslatorInterface
{
    /**
     * @var list<list<string>> texts of every batch request
     */
    public array $batches = [];

    /**
     * @var list<string> texts of single requests
     */
    public array $singles = [];

    /**
     * @param array<string, string> $dictionary
     * @param (Closure(list<array<string|Variable>>): list<array<string|Variable>>)|null $spoil
     */
    public function __construct(private readonly array $dictionary, private readonly Closure|null $spoil = null)
    {
    }

    /**
     * @param array<string|Variable> $pattern
     */
    private static function text(array $pattern): string
    {
        return implode('', array_map(static fn (string|Variable $item): string => is_string($item) ? $item : '{' . $item->value . '}', $pattern));
    }

    public function translateBatch(array $patterns, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $this->batches[] = array_map(self::text(...), $patterns);
        $result = array_map($this->translatePattern(...), $patterns);

        return $this->spoil === null ? $result : ($this->spoil)($result);
    }

    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $this->singles[] = self::text($pattern);

        return $this->translatePattern($pattern);
    }

    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        return new Translated('en', $this->translate($pattern, 'en', $toLocale, $context));
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }

    /**
     * @param array<string|Variable> $pattern
     *
     * @return array<string|Variable>
     */
    private function translatePattern(array $pattern): array
    {
        return array_map(fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item, $pattern);
    }
}
