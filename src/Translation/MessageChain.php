<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Translation;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Services\IcuMessages;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use Exception;

use function is_string;

/**
 * Asks the providers of whole messages, in order, for the messages that miss
 * variants in a language. An answer is stored only when it fits the message (the
 * same arguments and selectors, the plural forms of the language, the markup of
 * every variant when the text is XML); what no provider translated is left to the
 * variant path.
 *
 * @internal
 */
final readonly class MessageChain
{
    /**
     * @param MessageTranslatorInterface[] $providers
     */
    public function __construct(
        private array $providers,
        private ReadTranslateRepositoryInterface $readTranslates,
        private TranslationMemory $memory,
        private TranslatedMessageMapper $mapper,
        private IcuMessages $icu,
        private MarkedText $marked = new MarkedText(),
    ) {
    }

    /**
     * @param iterable<Group> $groups
     * @param array<string, list<string>> $notes what the files explain about the messages, by group id
     * @param array<string, list<string>> $keys the names of the messages in the file, by group id
     * @param Markup|null $markup the markup of the texts, when they are XML
     */
    public function translate(iterable $groups, string $locale, array $notes = [], array $keys = [], Markup|null $markup = null): void
    {
        if ($this->providers === []) {
            return;
        }

        $pending = [];
        $seen = [];

        foreach ($groups as $group) {
            if ($group->locale === $locale || isset($seen[$group->id->value])) {
                continue;
            }

            $seen[$group->id->value] = true;
            $missing = $this->missing($group, $locale);

            if ($missing !== []) {
                $note = $notes[$group->id->value] ?? [];
                $pending[$group->locale][] = ['group' => $group, 'missing' => $missing, 'note' => $note === [] ? null : implode("\n", $note), 'keys' => $keys[$group->id->value] ?? []];
            }
        }

        foreach ($pending as $fromLocale => $items) {
            $this->ask($fromLocale, $locale, $items, $markup);
        }
    }

    /**
     * Variants of the message not stored in $locale, by key.
     *
     * @return array<string, Types>
     */
    private function missing(Group $group, string $locale): array
    {
        $stored = $this->readTranslates->groupListByKey($group->id, $locale);
        $missing = [];

        foreach ($this->icu->cases($this->icu->parse($group->originalPattern))->types as $key => $variant) {
            if (!isset($stored[(string) $key])) {
                $missing[(string) $key] = $variant;
            }
        }

        return $missing;
    }

    /**
     * @param list<array{group: Group, missing: array<string, Types>, note: string|null, keys: list<string>}> $items
     */
    private function ask(string $fromLocale, string $toLocale, array $items, Markup|null $markup): void
    {
        // ids of the request, not of the storage: they mean nothing outside it and never turn into numbers
        $items = array_combine(array_map(static fn (int $index): string => 'm' . ($index + 1), array_keys($items)), $items);

        foreach ($this->providers as $provider) {
            if ($items === []) {
                return;
            }

            if (!$provider->canTranslate($toLocale, $fromLocale)) {
                continue;
            }

            $messages = [];

            foreach ($items as $id => $item) {
                $messages[$id] = new SourceMessage($item['group']->originalPattern, $item['group']->context, $item['note'], $item['keys']);
            }

            try {
                $answers = $provider->translateMessages($messages, $fromLocale, $toLocale);
            } catch (Exception) {
                continue; // the next provider, then the variant path
            }

            foreach ($answers as $id => $answer) {
                if (isset($items[$id]) && $this->store($items[$id]['group'], $items[$id]['missing'], $answer, $toLocale, $markup)) {
                    unset($items[$id]);
                }
            }
        }
    }

    /**
     * @param array<string, Types> $missing
     *
     * @return bool whether the answer fits the message
     */
    private function store(Group $group, array $missing, string $answer, string $locale, Markup|null $markup): bool
    {
        try {
            $original = $this->icu->parse($group->originalPattern);
            $slots = $this->mapper->map($original, $this->icu->parse($answer), $locale);
        } catch (Exception) {
            return false; // not a message
        }

        if (is_string($slots)) {
            return false;
        }

        if ($markup !== null) {
            $variants = $this->icu->cases($original)->types;

            foreach ($slots as $slot => $types) {
                if ($this->marked->difference($variants[SlotKey::base((string) $slot)], $types, $markup) !== null) {
                    return false;
                }
            }
        }

        foreach ($slots as $slot => $types) {
            $slot = (string) $slot;
            $key = SlotKey::base($slot);

            if (isset($missing[$key])) { // what a person wrote stays, with its plural forms
                $source = $this->memory->source($group, $key, $missing[$key]);
                $this->memory->link($group, $slot, $types, $locale, $source);
            }
        }

        return true;
    }
}
