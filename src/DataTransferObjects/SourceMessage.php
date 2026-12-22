<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * A message to translate whole: its ICU pattern, where it is used ($context, the same for
 * every translation of it) and what the file explains about it ($note, for a translator).
 *
 * $keys are the names it has in the file ("menu.open", "status.open"): a hint of what a short text is, for files
 * that explain nothing (PHP arrays, JSON). A hint only: one text under several keys has one translation, $context
 * is what tells them apart. A key that is the text itself (gettext, the JSON files of Laravel) is not given.
 */
final readonly class SourceMessage
{
    /**
     * @param list<string> $keys
     */
    public function __construct(
        public string $message,
        public string|null $context = null,
        public string|null $note = null,
        public array $keys = [],
    ) {
    }
}
