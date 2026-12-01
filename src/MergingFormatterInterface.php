<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

/**
 * A format whose files hold more than texts: comments, states, languages and strings the
 * translator does not store (XLIFF notes, String Catalog comments, PO references…).
 *
 * Such a file is updated rather than rebuilt: its texts are replaced and everything else stays.
 */
interface MergingFormatterInterface extends FormatterInterface
{
    /**
     * $base with the texts of $file: the source and the translations in $file are written into it,
     * a message $base lacks is added, one $file lacks is removed, and everything else of $base is
     * kept as it is, other languages of the file included.
     *
     * @throws TranslatorExceptionInterface $base is not a file of this format, or a message has no form in it
     */
    public function formatOver(TranslationFile $file, string $base): string;
}
