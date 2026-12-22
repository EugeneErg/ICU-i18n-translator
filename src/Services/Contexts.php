<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use function preg_match;
use function preg_quote;
use function str_replace;

/**
 * The contexts a caller gives to messages by their keys: "status.*" => "order status". A "*" is any part of a key,
 * dots included; the first that fits a key counts.
 *
 * @internal
 */
final class Contexts
{
    /**
     * @var array<array-key, true>
     */
    private array $used = [];

    /**
     * @param array<array-key, string> $contexts
     */
    public function __construct(private readonly array $contexts)
    {
    }

    public function of(string $key): string|null
    {
        foreach ($this->contexts as $pattern => $context) {
            $pattern = (string) $pattern;

            if (preg_match('/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/Dsu', $key) === 1) {
                $this->used[$pattern] = true;

                return $context;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function unused(): array
    {
        return array_map('strval', array_keys(array_diff_key($this->contexts, $this->used)));
    }
}
