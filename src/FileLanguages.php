<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

/**
 * How many languages a file format holds.
 */
enum FileLanguages
{
    /**
     * one language per file: JSON, YAML, PHP arrays, Android resources.
     */
    case One;

    /**
     * the source and one translation: XLIFF, gettext PO.
     */
    case SourceAndTarget;

    /**
     * every language in one file: Apple String Catalog.
     */
    case All;
}
