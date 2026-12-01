<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * A file as a tree: groups (FilePathContainer) and messages (ICU, parsed).
 *
 * A message is always Types, never a string: whether "{0}" in a file is a placeholder or
 * plain text is the file format's decision, made by its MessageSyntaxInterface.
 */
final readonly class FilePathContainer
{
    /**
     * @param array<self|Types> $children
     */
    public function __construct(
        public array $children = [],
    ) {
    }
}
