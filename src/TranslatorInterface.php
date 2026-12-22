<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;

/**
 * A provider of machine translation: Google, DeepL, a language model.
 */
interface TranslatorInterface
{
    /**
     * @param string|null $fromLocale null: from a language the provider detects
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool;

    /**
     * Translates the texts of the request, in as many calls of its service as it needs. A text that fails goes to
     * TranslationResult::$failures and costs no other one; an exception fails them all.
     */
    public function translate(TranslationRequest $request): TranslationResult;
}
