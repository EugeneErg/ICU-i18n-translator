<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;

/**
 * The text of a variant in a language, as StoredTranslations holds it.
 *
 * @internal
 */
final readonly class StoredText
{
    /**
     * @param string|null $sourceKey for a machine's text not written yet: the variant it was translated from
     * @param GroupTranslate|null $link the link in the storage, null until it is written
     */
    public function __construct(
        public string $pattern,
        public bool $machine,
        public string|null $sourceKey = null,
        public GroupTranslate|null $link = null,
    ) {
    }
}
