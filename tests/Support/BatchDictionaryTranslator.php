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

use function is_string;

/**
 * Dictionary provider that remembers its requests; $spoil can damage the result of one.
 */
final class BatchDictionaryTranslator implements TranslatorInterface
{
    /**
     * @var list<TranslationRequest>
     */
    public array $requests = [];

    /**
     * @param array<string, string> $dictionary
     * @param (Closure(array<int, Translated>): array<int, Translated>)|null $spoil
     */
    public function __construct(private readonly array $dictionary, private readonly Closure|null $spoil = null)
    {
    }

    /**
     * @return list<list<string>> the texts of every request
     */
    public function texts(): array
    {
        return array_map(
            static fn (TranslationRequest $request): array => array_values(array_map(static fn (SourceText $text): string => implode('', array_map(
                static fn (string|Variable $item): string => is_string($item) ? $item : '{' . $item->value . '}',
                $text->pattern,
            )), $request->texts)),
            $this->requests,
        );
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        $this->requests[] = $request;
        $result = array_map(fn (SourceText $text): Translated => new Translated(array_map(
            fn (string|Variable $item): string|Variable => is_string($item) ? strtr($item, $this->dictionary) : $item,
            $text->pattern,
        ), 'en'), $request->texts);

        return new TranslationResult($this->spoil === null ? $result : ($this->spoil)($result));
    }

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        return true;
    }
}
