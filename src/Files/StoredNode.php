<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;

/**
 * A file, an object or a message of a file as they are stored.
 *
 * @internal
 */
final readonly class StoredNode
{
    /**
     * @param array<array-key, self> $children by key, in the order of the file
     * @param Group|null $group the message; null for a file and an object, and for a message whose group is gone
     */
    public function __construct(
        public Path $path,
        public array $children = [],
        public Group|null $group = null,
    ) {
    }

    public function isMessage(): bool
    {
        return $this->path->groupId !== null;
    }

    /**
     * The messages under the node with the keys that lead to them.
     *
     * @param list<string> $keys the keys to the node itself
     *
     * @return iterable<non-empty-list<string>, self>
     */
    public function messages(array $keys = []): iterable
    {
        foreach ($this->children as $child) {
            $path = [...$keys, $child->path->value];

            if ($child->isMessage()) {
                yield $path => $child;
            } else {
                yield from $child->messages($path);
            }
        }
    }

    /**
     * The messages under the node, each once: one may stand under several keys.
     *
     * @return list<Group>
     */
    public function groups(): array
    {
        $groups = [];

        foreach ($this->messages() as $node) {
            if ($node->group !== null) {
                $groups[$node->group->id->value] = $node->group;
            }
        }

        return array_values($groups);
    }

    /**
     * The language the messages were written in: that of the first one.
     */
    public function sourceLocale(): string|null
    {
        return ($this->groups()[0] ?? null)?->locale;
    }
}
