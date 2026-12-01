<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Syntax;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * How messages are written in a file: as ICU, or in a syntax of their own
 * (Laravel ":name" and "a|b", printf "%1$s") that is turned into ICU and back.
 */
interface MessageSyntaxInterface
{
    /**
     * @param string $locale the language of the message: plural forms written by number need it
     *
     * @throws TranslatorExceptionInterface not a message of this syntax
     */
    public function toIcu(string $message, string $locale): Types;

    /**
     * @throws TranslatorExceptionInterface the message has no form in this syntax
     */
    public function fromIcu(Types $message, string $locale): string;
}
