<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Entities;

use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

/**
 * A translation linked to a variant of a message ($key).
 *
 * $sourceId is the text it was translated from by a provider; null when a person wrote it, or when it is the
 * message itself, in its own language.
 */
final readonly class GroupTranslate
{
    public function __construct(
        public GroupId $groupId,
        public string $key,
        public Translate $translate,
        public TranslateId|null $sourceId = null,
    ) {
    }
}
