<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;

/**
 * A text to store for a slot of a message.
 *
 * @internal
 */
final readonly class NewLink
{
    /**
     * @param list<GroupTranslate> $replaced what the slot had when it was read
     * @param bool $yields to what another process has stored for the slot since then: so does a machine's text, which
     *                     takes long to make, and not a person's
     */
    public function __construct(
        public GroupTranslate $link,
        public array $replaced,
        public bool $yields,
    ) {
    }
}
