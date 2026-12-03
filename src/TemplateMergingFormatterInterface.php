<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

/**
 * A format whose files are made from a template of their own (a gettext .pot), and brought up to date with it as
 * msgmerge does.
 */
interface TemplateMergingFormatterInterface extends MergingFormatterInterface
{
    /**
     * $base brought up to date with $template, with the texts of $file: the messages, their order and what the
     * template says of each (notes for translators, references, flags) come from $template; what only $base can
     * say (its header, a translator's comments, messages no longer in the template) stays.
     *
     * @throws TranslatorExceptionInterface $base or $template is not a file of this format, or a message has no form in it
     */
    public function formatOverTemplate(TranslationFile $file, string $base, string $template): string;
}
