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
 * - $machine says whether a translation still waits for a person: true when a provider made
 *   it (or a form of it), false when a person wrote or approved it, null when the file cannot
 *   say (JSON, PHP arrays) or for the message itself. Set on export; read on import, where it
 *   decides over the ImportMode: a file whose editor cleared the mark approves the text.
 */
final readonly class Message
{
    public function __construct(
        public Types $types,
        public string|null $context = null,
        public string|null $note = null,
        public bool|null $machine = null,
    ) {
    }
}
