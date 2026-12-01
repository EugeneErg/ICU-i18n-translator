<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * A message of a file: its ICU content and what the file says about it.
 *
 * - $context tells apart messages with the same text (gettext msgctxt: "Open" of a menu
 *   and "Open" of a status). It is part of what a translation is stored under, joined to
 *   the context of the file. Read when a file is added; not given back on export.
 * - $note explains the message to a translator (a PO "#." comment, an XLIFF <note>, a String
 *   Catalog comment). It is kept with the key of the file, given to providers of whole
 *   messages and back to formatters on export; changing it keeps the translations.
 */
final readonly class Message
{
    public function __construct(
        public Types $types,
        public string|null $context = null,
        public string|null $note = null,
    ) {
    }
}
