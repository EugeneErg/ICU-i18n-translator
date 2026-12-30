<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\LocaleNormalizer;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\IcuI18nTranslator\Translation\StoredTranslations;
use EugeneErg\IcuI18nTranslator\Translation\TranslatedMessageMapper;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function in_array;
use function is_string;

use const ARRAY_FILTER_USE_KEY;

/**
 * Translations made elsewhere come in: a file a person edited, a target of an XLIFF, a language of a String Catalog.
 *
 * @internal
 */
final readonly class TranslationImporter
{
    public function __construct(
        private Formatters $formatters,
        private FileTree $trees,
        private ReadGroupRepositoryInterface $readGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private TranslationMemory $memory,
        private TranslatedMessageMapper $mapper,
        private IcuMessages $icu,
        private LocaleNormalizer $locales,
        private MarkedText $marked = new MarkedText(),
    ) {
    }

    /**
     * The translations with the messages stored under the same keys.
     *
     * @param array<array-key, array{node: StoredNode, message: Message}> $found by path
     * @param array<string, string> $skipped
     */
    private static function pair(FilePathContainer $translations, StoredNode $stored, string $prefix, array &$found, array &$skipped): void
    {
        foreach ($translations->children as $value => $child) {
            $path = $prefix . $value;
            $node = $stored->children[$value] ?? null;

            if ($child instanceof FilePathContainer) {
                if ($node === null || $node->isMessage()) {
                    $skipped[KeyPath::shown($path)] = 'the file has no such object';
                } else {
                    self::pair($child, $node, $path . KeyPath::SEPARATOR, $found, $skipped);
                }
            } elseif ($node === null || !$node->isMessage()) {
                $skipped[KeyPath::shown($path)] = 'the file has no such message';
            } else {
                $found[$path] = ['node' => $node, 'message' => $child];
            }
        }
    }

    private static function importText(StoredTranslations $stored, Group $group, string $slot, Types $types, string $locale, Types $variant, ImportMode $mode): void
    {
        $current = $stored->of($group, $locale)[$slot] ?? null;
        $same = $current?->pattern === (string) $types;

        if ($mode === ImportMode::Machine) {
            // a person's translation stays
            if ($current === null || ($current->machine && !$same)) {
                $stored->writeMachine($group, $slot, $types, $locale, $variant);
            }

            return;
        }

        // read back, the same text keeps who made it; given by a person, it approves a machine's
        if (!$same || ($mode === ImportMode::Manual && $current->machine)) {
            $stored->write($group, $slot, $types, $locale, $variant);
        }
    }

    /**
     * The texts of $content become translations of the stored file's messages under the
     * same keys; the messages stay unchanged. A file that also holds its source language
     * (XLIFF, PO) contributes only its translations.
     *
     * @param list<string> $only normalized; the languages to take, every language of the file when empty
     * @param list<string> $except keys to leave as they are stored
     *
     * @throws TranslatorExceptionInterface
     */
    public function importTranslations(string $format, string $name, string $content, string $locale, array $only = [], ImportMode $mode = ImportMode::Manual, array $except = []): ImportResult
    {
        $formatter = $this->formatters->get($format);
        $file = $formatter->parse($content, $locale);
        $tree = $this->trees->file($name);
        $result = new ImportResult();

        foreach (count($file->trees) > 1 ? $file->translations() : $file->trees as $target => $translations) {
            $target = $this->locales->normalize($target);

            if ($only === [] || in_array($target, $only, true)) {
                $result = $result->merge($this->into($tree, $translations, $target, Formatters::markup($formatter), $mode, $except));
            }
        }

        return $result;
    }

    /**
     * The translations become those of the messages of the stored file under the same keys.
     *
     * @param list<string> $except
     *
     * @throws TranslatorExceptionInterface
     */
    public function into(StoredNode $tree, FilePathContainer $translations, string $locale, Markup|null $markup, ImportMode $mode, array $except = []): ImportResult
    {
        $skipped = [];
        $found = [];
        self::pair($translations, $tree, '', $found, $skipped);
        $except = array_flip($except);
        $found = array_filter($found, static fn (int|string $path): bool => !isset($except[KeyPath::shown($path)]), ARRAY_FILTER_USE_KEY);
        $stored = $this->memory->open($tree->groups(), [$locale]);
        $slots = [];
        $left = [];

        foreach ($found as $path => ['node' => $node, 'message' => $message]) {
            $result = $this->slots($node->group ?? throw new GroupNotFoundException(), $message->types, $locale, $markup);

            if (is_string($result)) {
                $skipped[KeyPath::shown($path)] = $result;
                $left[$path] = true;
            } else {
                $slots[$path] = $result;
            }
        }

        $elsewhere = $mode === ImportMode::Changes ? $this->elsewhere($found, $slots, $stored, $locale) : [];

        foreach ($slots as $path => $texts) {
            ['node' => $node, 'message' => $message] = $found[$path];
            $group = $node->group ?? throw new GroupNotFoundException();

            foreach ($texts as $slot => ['types' => $types, 'variant' => $variant]) {
                $slot = (string) $slot; // numeric slot keys come back as int array keys

                if ($message->machine === null && isset($elsewhere[$group->originalPattern . "\0" . $slot . "\0" . $types]) && !isset($stored->of($group, $locale)[$slot])) {
                    $skipped[KeyPath::shown($path)] = 'a machine made it for another context, it will be translated for this one';
                    $left[$path] = true;

                    continue;
                }

                // what the file says of the message decides over the mode: a cleared mark approves
                self::importText($stored, $group, $slot, $types, $locale, $variant, match ($message->machine) {
                    true => ImportMode::Machine,
                    false => ImportMode::Manual,
                    null => $mode,
                });
            }
        }

        $stored->flush();

        return new ImportResult(array_map(KeyPath::shown(...), array_keys(array_diff_key($found, $left))), $skipped);
    }

    /**
     * The texts of an imported translation by slot, with the variant of the message each stands for.
     *
     * @return array<array-key, array{types: Types, variant: Types}>|string or why the translation does not fit the message
     *
     * @throws TranslatorExceptionInterface
     */
    private function slots(Group $group, Types $translation, string $locale, Markup|null $markup): array|string
    {
        if ($group->locale === $locale) {
            return 'the message itself is in this language';
        }

        $original = $this->icu->parse($group->originalPattern);
        $slots = $this->mapper->map($original, $translation, $locale);

        if (is_string($slots)) {
            return $slots;
        }

        $variants = $this->icu->cases($original)->types;
        $result = [];

        foreach ($slots as $slot => $types) {
            $variant = $variants[SlotKey::base((string) $slot)];
            $reason = $markup === null ? null : $this->marked->difference($variant, $types, $markup);

            if ($reason !== null) {
                return $reason; // nothing of the message is stored
            }

            $result[$slot] = ['types' => $types, 'variant' => $variant];
        }

        return $result;
    }

    /**
     * Texts that providers made for the same messages in other contexts.
     *
     * A file of PHP or JSON cannot say who made a text. One read back after its message got a context of its own is
     * not stored under it yet, and would pass for a person's and stay for good, though it is the translation the
     * context was given to correct.
     *
     * @param array<array-key, array{node: StoredNode, message: Message}> $found by path
     * @param array<array-key, array<array-key, array{types: Types, variant: Types}>> $slots by path
     *
     * @return array<string, true> by message, slot and text
     */
    private function elsewhere(array $found, array $slots, StoredTranslations $stored, string $locale): array
    {
        $new = [];

        foreach ($slots as $path => $texts) {
            $group = $found[$path]['node']->group;

            foreach ($group === null ? [] : array_diff_key($texts, $stored->of($group, $locale)) as ['types' => $types]) {
                $new[] = (string) $types;
            }
        }

        $translates = $new === [] ? [] : $this->readTranslates->findMany(array_values(array_unique($new)), $locale);
        $links = array_values(array_filter(
            $translates === [] ? [] : $this->readTranslates->linksTo(array_map(static fn (Translate $translate): TranslateId => $translate->id, $translates)),
            static fn (GroupTranslate $link): bool => $link->sourceId !== null,
        ));
        $groups = [];

        foreach ($links as $link) {
            $groups[$link->groupId->value] = $link->groupId;
        }

        $patterns = [];

        foreach ($groups === [] ? [] : $this->readGroups->findMany(array_values($groups)) as $group) {
            $patterns[$group->id->value] = $group->originalPattern;
        }

        $result = [];

        foreach ($links as $link) {
            $pattern = $patterns[$link->groupId->value] ?? null;

            if ($pattern !== null) {
                $result[$pattern . "\0" . $link->key . "\0" . $link->translate->pattern] = true;
            }
        }

        return $result;
    }
}
