<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\PartialBatchException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use RuntimeException;

use function array_map;
use function implode;
use function in_array;
use function is_string;
use function strtr;

/**
 * A batch provider over a dictionary that cannot translate the texts of $refused: with $partial it says so with
 * PartialBatchException and keeps the rest of the batch, without it the whole batch fails.
 */
final class RefusingTranslator implements BatchTranslatorInterface
{
    /**
     * @var list<list<string>>
     */
    public array $batches = [];

    /**
     * @var list<string>
     */
    public array $singles = [];

    /**
     * @param array<string, string> $dictionary
     * @param list<string> $refused
     */
    public function __construct(private readonly array $dictionary, private readonly array $refused = [], private readonly bool $partial = true)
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
        $translated = [];
        $refused = null;

        foreach ($patterns as $position => $pattern) {
            if (in_array(self::text($pattern), $this->refused, true)) {
                $refused = new RuntimeException('Cannot translate "' . self::text($pattern) . '".');

                continue;
            }

            $translated[$position] = $this->translated($pattern);
        }

        if ($refused === null) {
            return array_values($translated);
        }

        throw $this->partial ? new PartialBatchException($translated, $refused) : $refused;
    }

    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $this->singles[] = self::text($pattern);

        if (in_array(self::text($pattern), $this->refused, true)) {
            throw new RuntimeException('Cannot translate "' . self::text($pattern) . '".');
        }

        return $this->translated($pattern);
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
     * @return list<string|Variable>
     */
    private function translated(array $pattern): array
    {
        return array_values(array_map(fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item, $pattern));
    }
}
