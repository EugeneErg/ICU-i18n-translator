<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

/**
 * A file as a tree: groups (FilePathContainer) and messages.
 *
 * A message is always parsed ICU (Message::$types), never a string: whether "{0}" in a file is a placeholder or
 * plain text is the file format's decision, made by its MessageSyntaxInterface.
 */
final readonly class FilePathContainer
{
    /**
     * @param array<Message|self> $children
     */
    public function __construct(
        public array $children = [],
    ) {
    }
}
