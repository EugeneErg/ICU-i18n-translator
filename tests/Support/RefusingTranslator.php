<?php

declare(strict_types=1);

namespace Tests\Support;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use RuntimeException;

use function in_array;
use function is_string;

/**
 * A provider over a dictionary that cannot translate the texts of $refused: with $partial it says so and gives the
 * rest, without it the whole request fails.
 */
final class RefusingTranslator implements TranslatorInterface
{
    /**
     * @var list<list<string>>
     */
    public array $requests = [];

    /**
     * @param array<string, string> $dictionary
     * @param list<string> $refused
     */
    public function __construct(private readonly array $dictionary, private readonly array $refused = [], private readonly bool $partial = true)
    {
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $translated = [];
        $failures = [];
        $texts = [];

        foreach ($request->texts as $index => $source) {
            $text = $texts[] = implode('', array_map(
                static fn (string|Variable $item): string => is_string($item) ? $item : '{' . $item->value . '}',
                $source->pattern,
            ));

            if (in_array($text, $this->refused, true)) {
                $failures[$index] = new RuntimeException('Cannot translate "' . $text . '".');
            } else {
                $translated[$index] = new Translated(array_map(
                    fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item,
                    $source->pattern,
                ), 'en');
            }
        }

        $this->requests[] = $texts;

        if (!$this->partial && $failures !== []) {
            throw array_values($failures)[0];
        }

        return new TranslationResult($translated, $failures);
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }
}
