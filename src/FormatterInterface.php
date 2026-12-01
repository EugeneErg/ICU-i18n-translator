<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

/**
 * A file format: its structure. The syntax of the messages in it (ICU, Laravel, printf)
 * is usually a MessageSyntaxInterface the formatter is given.
 */
interface FormatterInterface
{
    public function languages(): FileLanguages;

    /**
     * @param string $locale the language of the file; for a format that names its languages
     *                       itself (XLIFF, PO, a String Catalog) the language when it does not
     *
     * @throws TranslatorExceptionInterface the content is not a file of this format
     */
    public function parse(string $content, string $locale): TranslationFile;

    /**
     * @param TranslationFile $file as many languages as languages() says: the one language, the
     *                              source and the target, or the source and every requested target
     *
     * @throws TranslatorExceptionInterface a message has no form in this format
     */
    public function format(TranslationFile $file): string;
}
