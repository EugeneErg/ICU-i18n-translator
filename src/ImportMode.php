<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

/**
 * Who the imported translations are from.
 */
enum ImportMode
{
    /**
     * A person's: every imported text becomes a manual translation, the same text too (it is approved).
     */
    case Manual;

    /**
     * A person's where they changed something: a text that differs from the stored one becomes manual,
     * the same text keeps who made it. For a file the translator wrote and that is read back.
     */
    case Changes;

    /**
     * A machine's (another tool's): imported texts are machine translations; a person's ones stay.
     */
    case Machine;
}
