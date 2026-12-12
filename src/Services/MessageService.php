<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\Translation\VariantTranslator;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * Formats a message in another language, translating and remembering what is missing.
 *
 * @internal
 */
final readonly class MessageService
{
    public function __construct(
        private ReadGroupRepositoryInterface $readGroups,
        private WriteGroupRepositoryInterface $writeGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private TranslationMemory $memory,
        private MessageChain $messageChain,
        private VariantTranslator $variantTranslator,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
    ) {
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function translateText(string $text, string $toLocale, string|null $fromLocale, string|null $context): string
    {
        return $this->translateMessage($this->icu->quote($text), [], $toLocale, $fromLocale, $context);
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateMessage(
        string $pattern,
        array $values,
        string $toLocale,
        string|null $fromLocale,
        string|null $context,
    ): string {
        $types = $this->icu->parse($pattern);
        $cases = $this->icu->cases($types);
        // the slot follows the plural rules of the target language; its base key is the variant to translate
        $slot = $this->icu->format($toLocale, (string) $this->localeVariator->forLocale($cases->variator, $toLocale), $values);
        $key = SlotKey::base($slot);
        $variant = $cases->types[$key];
        $group = $this->readGroups->findByPattern(originalPattern: (string) $types, context: $context, locale: $fromLocale);

        if ($group === null && $fromLocale === null) {
            // an unknown message in an unknown language: maybe the text is a stored translation
            $known = $this->readTranslates->find(pattern: (string) $variant);

            if ($known === null) {
                return $this->translateDetected($types, $cases, $key, $variant, $values, $toLocale, $context);
            }

            $fromLocale = $known->locale;
        }

        $group ??= $this->writeGroups->create(
            originalPattern: (string) $types,
            pattern: (string) $cases->variator,
            context: $context,
            locale: $fromLocale,
        );
        $translate = $this->memory->findSlot($group->id, $slot, $toLocale);

        if ($translate === null) {
            // the whole message first, the needed variant alone if no provider of messages could
            $this->messageChain->translate([$group], $toLocale);
            $translate = $this->memory->findSlot($group->id, $slot, $toLocale)
                ?? (SlotKey::isDerived($slot) ? $this->memory->slot($group, $slot, $variant, $toLocale) : null)
                ?? $this->memory->variant($group, $key, $variant, $toLocale);
        }

        return $this->icu->format($toLocale, $translate->pattern, $values);
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    private function translateDetected(
        Types $types,
        Cases $cases,
        string $key,
        Types $variant,
        array $values,
        string $toLocale,
        string|null $context,
    ): string {
        [$fromLocale, $translated] = $this->variantTranslator->translateWithDetect($variant, $toLocale, $context);
        $group = $this->readGroups->findByPattern(originalPattern: (string) $types, context: $context, locale: $fromLocale)
            ?? $this->writeGroups->create(
                originalPattern: (string) $types,
                pattern: (string) $cases->variator,
                context: $context,
                locale: $fromLocale,
            );
        $source = $this->memory->source($group, $key, $variant);
        $translate = $fromLocale === $toLocale ? $source : $this->memory->link($group, $key, $translated, $toLocale, $source);

        return $this->icu->format($toLocale, $translate->pattern, $values);
    }
}
