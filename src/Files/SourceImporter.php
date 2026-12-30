<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\SourceLanguageMissingException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\LocaleNormalizer;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

/**
 * A file of the source language comes in: the stored file becomes equal to it.
 *
 * Changed messages point to their new group, removed keys disappear, a key may turn from a message into a branch and
 * back. Groups are never deleted here: they are shared by every file that has the same message and keep its
 * translations.
 *
 * @internal
 */
final readonly class SourceImporter
{
    public function __construct(
        private Formatters $formatters,
        private FileTree $trees,
        private ReadGroupRepositoryInterface $readGroups,
        private WriteGroupRepositoryInterface $writeGroups,
        private TranslationImporter $translations,
        private IcuMessages $icu,
        private LocaleNormalizer $locales,
        private MarkedText $marked = new MarkedText(),
    ) {
    }

    /**
     * The context of the file narrowed by the one given to the key and that of the message: "checkout / menu".
     */
    private static function context(string|null ...$parts): string|null
    {
        $parts = array_filter($parts, static fn (string|null $part): bool => $part !== null && $part !== '');

        return $parts === [] ? null : implode(' / ', $parts);
    }

    /**
     * What to store of the source language. A message without a group was skipped: what is stored under its key stays.
     *
     * @param array<array-key, Group> $groups by path
     *
     * @return list<FileNode>
     */
    private static function nodes(FilePathContainer $tree, string $prefix, StoredNode|null $stored, array $groups): array
    {
        $result = [];

        foreach ($tree->children as $value => $child) {
            $value = (string) $value;
            $current = $stored->children[$value] ?? null;

            if ($child instanceof FilePathContainer) {
                $result[] = new FileNode($value, self::nodes($child, $prefix . $value . KeyPath::SEPARATOR, $current, $groups));
            } elseif (isset($groups[$prefix . $value])) {
                $result[] = new FileNode($value, groupId: $groups[$prefix . $value]->id, note: $child->note);
            } elseif ($current !== null) {
                $result[] = FileNode::from($current);
            }
        }

        return $result;
    }

    /**
     * The stored file becomes equal to the source language of $content; the other languages
     * the file holds (an XLIFF target, a String Catalog) are imported as translations.
     *
     * @param array<array-key, string> $contexts by key, see Contexts
     *
     * @throws TranslatorExceptionInterface
     */
    public function addFile(string $format, string $name, string $content, string $locale, string|null $context, array $contexts): ImportResult
    {
        $formatter = $this->formatters->get($format);
        $markup = Formatters::markup($formatter);
        $file = $formatter->parse($content, $locale);
        $sourceLocale = $this->locales->normalize($file->sourceLocale);
        $source = $file->source() ?? throw new SourceLanguageMissingException($file->sourceLocale);
        $contexts = new Contexts($contexts);
        $messages = [];
        $skipped = [];
        $this->readMessages($source, '', $context, $contexts, $markup, $messages, $skipped);
        $groups = $this->groups($messages, $sourceLocale);
        $tree = $this->trees->save($name, static fn (StoredNode $stored): array => self::nodes($source, '', $stored, $groups));
        $result = new ImportResult(array_map(KeyPath::shown(...), array_keys($messages)), $skipped, $contexts->unused());

        foreach ($file->translations() as $target => $translations) {
            $result = $result->merge($this->translations->into($tree, $translations, $this->locales->normalize($target), $markup, ImportMode::Manual));
        }

        return $result;
    }

    /**
     * The messages of the source language by path; a key with a text that is not well formed goes to $skipped.
     *
     * @param array<array-key, array{types: Types, context: string|null}> $messages
     * @param array<string, string> $skipped
     *
     * @throws TranslatorExceptionInterface
     */
    private function readMessages(
        FilePathContainer $tree,
        string $prefix,
        string|null $context,
        Contexts $contexts,
        Markup|null $markup,
        array &$messages,
        array &$skipped,
    ): void {
        foreach ($tree->children as $value => $child) {
            $path = $prefix . $value;
            $key = KeyPath::shown($path);

            if ($child instanceof FilePathContainer) {
                $this->readMessages($child, $path . KeyPath::SEPARATOR, $context, $contexts, $markup, $messages, $skipped);

                continue;
            }

            $reason = $markup === null ? null : $this->malformed($child->types, $markup);

            if ($reason === null) {
                $messages[$path] = ['types' => $child->types, 'context' => self::context($context, $contexts->of($key), $child->context)];
            } else {
                $skipped[$key] = $reason;
            }
        }
    }

    /**
     * The stored messages by path in the file, the new ones created.
     *
     * @param array<array-key, array{types: Types, context: string|null}> $messages
     *
     * @return array<array-key, Group>
     */
    private function groups(array $messages, string $locale): array
    {
        if ($messages === []) {
            return [];
        }

        $id = static fn (Group|GroupKey $key): string => $key->originalPattern . "\0" . ($key->context === null ? '' : "\1" . $key->context);
        $keys = array_map(static fn (array $message): GroupKey => new GroupKey((string) $message['types'], $message['context']), $messages);
        $wanted = [];

        foreach ($keys as $key) {
            $wanted[$id($key)] = $key;
        }

        $found = [];

        foreach ($this->readGroups->findByKeys(array_values($wanted), $locale) as $group) {
            $found[$id($group)] = $group;
        }

        $new = array_map(
            fn (GroupKey $key): NewGroup => new NewGroup(
                $key->originalPattern,
                (string) $this->icu->cases($this->icu->parse($key->originalPattern))->variator,
                $locale,
                $key->context,
            ),
            array_values(array_diff_key($wanted, $found)),
        );

        foreach ($new === [] ? [] : $this->writeGroups->createMany($new) as $group) {
            $found[$id($group)] = $group;
        }

        return array_map(static fn (GroupKey $key): Group => $found[$id($key)], $keys);
    }

    /**
     * Why a message of a file with markup is not well formed, or null when it is.
     */
    private function malformed(Types $message, Markup $markup): string|null
    {
        $reason = $this->marked->malformation($message, $markup);

        if ($reason !== null) {
            return 'the message is not well-formed markup: ' . $reason;
        }

        foreach ($this->icu->cases($message)->types as $variant) {
            $reason = $this->marked->difference($variant, $variant, $markup);

            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }
}
