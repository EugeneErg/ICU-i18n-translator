<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * Outcome of addFile(): which messages were stored and which were left out and why.
 * Keys are paths inside the file joined with dots ("auth.errors.invalid").
 */
final readonly class ImportResult
{
    /**
     * @param list<string> $imported
     * @param array<string, string> $skipped key => reason
     * @param list<string> $unusedContexts the keys of addFile()'s $contexts that no message of the file has: a typo, perhaps
     */
    public function __construct(
        public array $imported = [],
        public array $skipped = [],
        public array $unusedContexts = [],
    ) {
    }

    public function merge(self $other): self
    {
        return new self(
            [...$this->imported, ...$other->imported],
            $this->skipped + $other->skipped,
            [...$this->unusedContexts, ...$other->unusedContexts],
        );
    }
}
