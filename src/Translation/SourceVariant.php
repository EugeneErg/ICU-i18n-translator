<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * A flat variant of a message to translate, and what is known of the message.
 *
 * @internal
 */
final readonly class SourceVariant
{
    /**
     * @param list<string> $keys
     */
    public function __construct(
        public Types $types,
        public string|null $context = null,
        public string|null $note = null,
        public array $keys = [],
    ) {
    }
}
