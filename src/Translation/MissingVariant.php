<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * A slot of a message to translate, and what is known of the message.
 *
 * @internal
 */
final readonly class MissingVariant
{
    /**
     * @param string $slot a variant of the message, or a plural form of the language that it has not
     *                     ("1@plural:count=few")
     * @param Types $variant the variant of the slot, for such a form the one it comes from
     * @param list<string> $notes what the file explains about the message
     * @param list<string> $keys the names of the message in the file
     * @param array{slot: string, variant: Types}|null $like what to translate for the slot instead of its variant, whose
     *                                                       text is for one number of the form only (see WiderForms)
     */
    public function __construct(
        public Group $group,
        public string $slot,
        public Types $variant,
        public array $notes = [],
        public array $keys = [],
        public array|null $like = null,
    ) {
    }

    public function asItIs(): self
    {
        return new self($this->group, $this->slot, $this->variant, $this->notes, $this->keys);
    }
}
