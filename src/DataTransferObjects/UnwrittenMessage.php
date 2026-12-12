<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

use function implode;

/**
 * A translation the format of a file cannot write ("|" in a Laravel line, say): left out of the file, as if it
 * were not translated yet.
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
