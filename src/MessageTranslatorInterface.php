<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;

/**
 * A provider that translates whole ICU messages — every plural form and select
 * branch at once, so it can agree them with the grammar of the target language.
 * Used for the messages of files and of translateMessage(); plain text goes through
 * TranslatorInterface.
 *
 * Every returned message is checked: the same arguments, the same selectors, plural
 * forms of the target language. A message that is missing or fails the check goes to
 * the next provider and in the end to the providers of TranslatorInterface, variant
 * by variant. One object may implement both interfaces.
 */
interface MessageTranslatorInterface
{
    /**
     * @param array<string, SourceMessage> $messages by an id of the caller
     *
     * @return array<string, string> ICU messages in $toLocale by the same ids; leave out what failed
     */
    public function translateMessages(array $messages, string $fromLocale, string $toLocale): array;

    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool;
}
