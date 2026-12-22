<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;

/**
 * A key of a file to store: with a group it is a message, without one a file or an object of one.
 */
final readonly class NewPath
{
    public function __construct(
        public string $value,
        public PathId|null $parentId = null,
        public GroupId|null $groupId = null,
        public string|null $note = null,
    ) {
    }
}
