<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

/**
 * An object or a message of a file as they are to be stored.
 *
 * @internal
 */
final readonly class FileNode
{
    /**
     * @param list<self> $children
     * @param GroupId|null $groupId the message; null for an object
     */
    public function __construct(
        public string $value,
        public array $children = [],
        public GroupId|null $groupId = null,
        public string|null $note = null,
    ) {
    }

    public static function from(StoredNode $node): self
    {
        return new self($node->path->value, array_map(self::from(...), array_values($node->children)), $node->path->groupId, $node->path->note);
    }

    public function equals(Path $path): bool
    {
        return $this->value === $path->value && $this->groupId?->value === $path->groupId?->value && $this->note === $path->note;
    }
}
