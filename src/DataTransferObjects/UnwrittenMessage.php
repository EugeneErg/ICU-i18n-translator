<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

use function implode;

/**
 * A translation left out of a file, as if it were not translated yet: its format cannot write it ("|" in a Laravel
 * line, say), or no provider made it. $reason says which.
 */
final readonly class UnwrittenMessage
{
    /**
     * @param list<string> $path the keys from the root of the file to the message
     */
    public function __construct(
        public array $path,
        public string $locale,
        public TranslatorExceptionInterface $reason,
    ) {
    }

    /**
     * The keys joined with dots: "cart.files".
     */
    public function key(): string
    {
        return implode('.', $this->path);
    }
}
