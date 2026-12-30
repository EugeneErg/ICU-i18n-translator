<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\GroupKey;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewPath;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatCannotMergeException;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\SourceLanguageMissingException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnsupportedLanguagesException;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Glossary;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Plural\WiderForms;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\TemplateMergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\MissingVariant;
use EugeneErg\IcuI18nTranslator\Translation\StoredTranslations;
use EugeneErg\IcuI18nTranslator\Translation\TranslatedMessageMapper;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\Translation\Words;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function in_array;
use function is_string;

use const ARRAY_FILTER_USE_KEY;

/**
 * Localization files: a tree of paths whose leaves point to message groups.
 *
 * Uploading a file makes the stored tree equal to it: changed messages point to
 * their new group, removed keys disappear, a key may turn from a message into a
 * branch and back. Groups are never deleted here — they are shared by every file
 * that has the same message and keep its translations.
 *
 * @internal
 */
final readonly class FileService
{
    /**
     * Between the parts of a path that is an array key here: with a dot, "a.b" and "b" under "a" would be one message.
     */
    private const SEPARATOR = "\0";

    /**
     * @param FormatterInterface[] $formatters
     */
    public function __construct(
        private FileTree $trees,
        private ReadPathRepositoryInterface $readPaths,
        private WritePathRepositoryInterface $writePaths,
        private ReadGroupRepositoryInterface $readGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private WriteGroupRepositoryInterface $writeGroups,
        private TranslationMemory $memory,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
        private TranslatedMessageMapper $mapper,
        private MessageChain $messageChain,
        private array $formatters,
        private LocaleNormalizer $locales = new LocaleNormalizer(),
        private MarkedText $marked = new MarkedText(),
        private FileWriter $writer = new FileWriter(),
        private WiderForms $widerForms = new WiderForms(),
        private Words $words = new Words(),
    ) {
    }

    /**
     * A key as people write it: "menu.open".
     */
    private static function key(int|string $path): string
    {
        return str_replace(self::SEPARATOR, '.', (string) $path);
    }

    private static function markup(FormatterInterface $formatter): Markup|null
    {
        return $formatter instanceof MarkupFormatterInterface ? $formatter->markup() : null;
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
     * The name of a message in its file, "menu.open", or null when it says nothing of the message: it is the text
     * itself, as in gettext and the JSON files of Laravel, or a bare number.
     *
     * @param non-empty-list<string> $path
     */
    private static function name(array $path, string $text): string|null
    {
        $name = implode('.', $path);

        return $path[count($path) - 1] === $text || preg_match('/^[^\\s\\p{C}]*\\p{L}[^\\s\\p{C}]*$/Du', $name) !== 1 ? null : $name;
    }

    /**
     * The language the file's messages were written in: that of its first message.
     */
    private static function sourceLocale(StoredNode $tree): string|null
    {
        return (self::messages($tree)[0] ?? null)?->locale;
    }

    /**
     * @return list<Group>
     */
    private static function messages(StoredNode $tree): array
    {
        $groups = [];

        foreach ($tree->messages() as $node) {
            if ($node->group !== null) {
                $groups[$node->group->id->value] = $node->group;
            }
        }

        return array_values($groups);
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
                $result[] = new FileNode($value, self::nodes($child, $prefix . $value . self::SEPARATOR, $current, $groups));
            } elseif (isset($groups[$prefix . $value])) {
                $result[] = new FileNode($value, groupId: $groups[$prefix . $value]->id, note: $child->note);
            } elseif ($current !== null) {
                $result[] = FileNode::from($current);
            }
        }

        return $result;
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
                    $skipped[self::key($path)] = 'the file has no such object';
                } else {
                    self::pair($child, $node, $path . self::SEPARATOR, $found, $skipped);
                }
            } elseif ($node === null || !$node->isMessage()) {
                $skipped[self::key($path)] = 'the file has no such message';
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
     * Whether a provider made the message in $locale, or a form of it; null for the message itself.
     */
    private static function machine(Group $group, StoredTranslations $stored, string $locale): bool|null
    {
        if ($group->locale === $locale) {
            return null;
        }

        foreach ($stored->of($group, $locale) as $text) {
            if ($text->machine) {
                return true;
            }
        }

        return false;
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
        $formatter = $this->formatter($format);
        $markup = self::markup($formatter);
        $file = $formatter->parse($content, $locale);
        $sourceLocale = $this->locales->normalize($file->sourceLocale);
        $source = $file->source() ?? throw new SourceLanguageMissingException($file->sourceLocale);
        $contexts = new Contexts($contexts);
        $messages = [];
        $skipped = [];
        $this->readMessages($source, '', $context, $contexts, $markup, $messages, $skipped);
        $groups = $this->groups($messages, $sourceLocale);
        $tree = $this->trees->save($name, static fn (StoredNode $stored): array => self::nodes($source, '', $stored, $groups));
        $result = new ImportResult(array_map(self::key(...), array_keys($messages)), $skipped, $contexts->unused());

        foreach ($file->translations() as $target => $translations) {
            $result = $result->merge($this->import($tree, $translations, $this->locales->normalize($target), $markup, ImportMode::Manual));
        }

        return $result;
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
        $formatter = $this->formatter($format);
        $file = $formatter->parse($content, $locale);
        $tree = $this->trees->file($name);
        $result = new ImportResult();

        foreach (count($file->trees) > 1 ? $file->translations() : $file->trees as $target => $translations) {
            $target = $this->locales->normalize($target);

            if ($only === [] || in_array($target, $only, true)) {
                $result = $result->merge($this->import($tree, $translations, $target, self::markup($formatter), $mode, $except));
            }
        }

        return $result;
    }

    /**
     * @param list<string> $locales normalized; one for a format of one language or of a source and
     *                              a target, any number for a format of all languages
     *
     * @throws TranslatorExceptionInterface
     */
    public function getFile(string $format, string $name, array $locales): string
    {
        $formatter = $this->formatter($format);

        [$file, $untranslated] = $this->translationFile($formatter, $name, $locales);

        return $this->writer->write($formatter, $file, $formatter->format(...), $untranslated);
    }

    /**
     * $base, the file as it is now, with the stored texts written into it.
     *
     * @param list<string> $locales normalized; when empty, the languages $base holds (not for a format of one language)
     *
     * @throws TranslatorExceptionInterface
     */
    public function updateFile(string $format, string $name, string $base, array $locales): string
    {
        $formatter = $this->formatter($format);

        if (!$formatter instanceof MergingFormatterInterface) {
            throw new FormatCannotMergeException($format);
        }

        [$file, $untranslated] = $this->translationFile($formatter, $name, $this->baseLocales($formatter, $name, $base, $locales));

        return $this->writer->write($formatter, $file, static fn (TranslationFile $file): string => $formatter->formatOver($file, $base), $untranslated);
    }

    /**
     * $base brought up to date with its template, with the stored texts written into it.
     *
     * @param list<string> $locales normalized; when empty, the languages $base holds (not for a format of one language)
     *
     * @throws TranslatorExceptionInterface
     */
    public function updateFileFromTemplate(string $format, string $name, string $base, string $template, array $locales): string
    {
        $formatter = $this->formatter($format);

        if (!$formatter instanceof TemplateMergingFormatterInterface) {
            throw FormatCannotMergeException::withTemplate($format);
        }

        [$file, $untranslated] = $this->translationFile($formatter, $name, $this->baseLocales($formatter, $name, $base, $locales));

        return $this->writer->write($formatter, $file, static fn (TranslationFile $file): string => $formatter->formatOverTemplate($file, $base, $template), $untranslated);
    }

    public function findFile(string $fileName): Path|null
    {
        return $this->readPaths->findRoot($fileName);
    }

    /**
     * @return Path[]
     *
     * @throws InvalidPaginationException
     */
    public function getFiles(int $pageSize, int $page): array
    {
        if ($pageSize < 1 || $page < 1) {
            throw new InvalidPaginationException($pageSize, $page);
        }

        return $this->readPaths->listRoot(offset: ($page - 1) * $pageSize, limit: $pageSize);
    }

    /**
     * @return list<string>
     *
     * @throws TranslatorExceptionInterface
     */
    public function machineKeys(string $name, string $locale): array
    {
        $tree = $this->trees->file($name);
        $stored = $this->memory->open(self::messages($tree), [$locale]);
        $result = [];

        foreach ($tree->messages() as $keys => $node) {
            if ($node->group !== null && self::machine($node->group, $stored, $locale) === true) {
                $result[] = implode('.', $keys);
            }
        }

        return $result;
    }

    /**
     * @param list<string> $words only of the messages that have one of them; of all when empty
     *
     * @throws TranslatorExceptionInterface
     */
    public function deleteMachineTranslations(string $name, string $locale, array $words): int
    {
        $messages = self::messages($this->trees->file($name));

        if ($words !== []) {
            $messages = array_values(array_filter($messages, fn (Group $group): bool => $this->mentions($group, $words)));
        }

        return $this->memory->open($messages, [$locale])->deleteMachine($messages, $locale);
    }

    /**
     * @return list<Path>
     */
    public function getFileBranch(PathId $parentId): array
    {
        return $this->readPaths->listByParentIds([$parentId]);
    }

    public function createEmptyFile(string $fileName): PathId
    {
        return $this->trees->root($fileName)->id;
    }

    public function addFilePath(PathId $parentId, string $value): PathId
    {
        return $this->writePaths->createMany([new NewPath($value, $parentId)])[0]->id;
    }

    public function deleteFileBranch(PathId $pathId): void
    {
        $this->trees->delete($pathId);
    }

    /**
     * The languages to write into $base: $locales, or for a file of several languages without them, those it holds.
     *
     * @param list<string> $locales
     *
     * @return list<string>
     *
     * @throws TranslatorExceptionInterface
     */
    private function baseLocales(FormatterInterface $formatter, string $name, string $base, array $locales): array
    {
        // a file of several languages says which it holds; one of a single language does not
        if ($locales !== [] || $formatter->languages() === FileLanguages::One) {
            return $locales;
        }

        $current = $formatter->parse($base, self::sourceLocale($this->trees->file($name)) ?? '');

        return array_map($this->locales->normalize(...), $current->targetLocales());
    }

    /**
     * The stored file in $locales, with missing translations made.
     *
     * @param list<string> $locales
     *
     * @return array{TranslationFile, list<UnwrittenMessage>} the file, and the messages left out of it: no provider
     *                                                        translated them
     *
     * @throws TranslatorExceptionInterface
     */
    private function translationFile(FormatterInterface $formatter, string $name, array $locales): array
    {
        $tree = $this->trees->file($name);
        $locales = array_values(array_unique($locales));
        $languages = $formatter->languages();

        if ($languages !== FileLanguages::All && count($locales) !== 1) {
            throw new UnsupportedLanguagesException($languages, $locales);
        }

        $sourceLocale = self::sourceLocale($tree) ?? $locales[0] ?? throw new UnsupportedLanguagesException($languages, $locales);
        $wanted = $languages === FileLanguages::One ? $locales : array_values(array_unique([$sourceLocale, ...$locales]));
        $markup = self::markup($formatter);
        $stored = $this->memory->open(self::messages($tree), $wanted);
        $trees = [];
        $untranslated = [];

        foreach ($wanted as $locale) {
            $failures = [];

            if ($locale !== $sourceLocale) {
                $items = $this->variants($tree, $locale, $markup);
                // whole messages first; the variants no provider of them translated go one by one
                $this->messageChain->translate($stored, $items, $locale, $markup);
                $failures = $this->memory->translateMissing($stored, $items, $locale, $markup);
            }

            $trees[$locale] = $this->translated($tree, $stored, $locale, $markup, $failures, $untranslated);
        }

        return [new TranslationFile($sourceLocale, $trees), $untranslated];
    }

    /**
     * @throws FormatNotFoundException
     */
    private function formatter(string $format): FormatterInterface
    {
        return $this->formatters[$format] ?? throw FormatNotFoundException::named($format, array_map('strval', array_keys($this->formatters)));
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
            $key = self::key($path);

            if ($child instanceof FilePathContainer) {
                $this->readMessages($child, $path . self::SEPARATOR, $context, $contexts, $markup, $messages, $skipped);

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
     * @param list<string> $except
     *
     * @throws TranslatorExceptionInterface
     */
    private function import(StoredNode $tree, FilePathContainer $translations, string $locale, Markup|null $markup, ImportMode $mode, array $except = []): ImportResult
    {
        $skipped = [];
        $found = [];
        self::pair($translations, $tree, '', $found, $skipped);
        $except = array_flip($except);
        $found = array_filter($found, static fn (int|string $path): bool => !isset($except[self::key($path)]), ARRAY_FILTER_USE_KEY);
        $stored = $this->memory->open(self::messages($tree), [$locale]);
        $slots = [];
        $left = [];

        foreach ($found as $path => ['node' => $node, 'message' => $message]) {
            $result = $this->slots($node->group ?? throw new GroupNotFoundException(), $message->types, $locale, $markup);

            if (is_string($result)) {
                $skipped[self::key($path)] = $result;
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
                    $skipped[self::key($path)] = 'a machine made it for another context, it will be translated for this one';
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

        return new ImportResult(array_map(self::key(...), array_keys(array_diff_key($found, $left))), $skipped);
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

    /**
     * @param list<string> $words
     *
     * @throws TranslatorExceptionInterface
     */
    private function mentions(Group $group, array $words): bool
    {
        $text = $this->words->ofAll($this->icu->cases($this->icu->parse($group->originalPattern))->types);

        foreach ($words as $word) {
            if (Glossary::mentions($text, $word)) {
                return true;
            }
        }

        return false;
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

    /**
     * Every variant of the messages of the file and every plural form of $locale that they have not, with the notes
     * and names of the messages: one message may stand under several keys.
     *
     * @return list<MissingVariant>
     *
     * @throws TranslatorExceptionInterface
     */
    private function variants(StoredNode $tree, string $locale, Markup|null $markup): array
    {
        $messages = [];

        foreach ($tree->messages() as $path => $node) {
            $group = $node->group ?? throw new GroupNotFoundException();

            $messages[$group->id->value] ??= ['group' => $group, 'notes' => [], 'keys' => []];
            $name = self::name($path, $group->originalPattern);

            if ($node->path->note !== null && !in_array($node->path->note, $messages[$group->id->value]['notes'], true)) {
                $messages[$group->id->value]['notes'][] = $node->path->note;
            }

            if ($name !== null) {
                $messages[$group->id->value]['keys'][] = $name;
            }
        }

        $result = [];

        foreach ($messages as ['group' => $group, 'notes' => $notes, 'keys' => $keys]) {
            $cases = $this->icu->cases($this->icu->parse($group->originalPattern));

            $wider = $this->widerForms->of($cases, $group->locale, $locale);

            // every variant, then the plural forms of the language that the message has not, from the variants they come from
            $slots = [
                ...array_map('strval', array_keys($cases->types)),
                ...array_filter(
                    $this->localeVariator->keys($this->localeVariator->forLocale($cases->variator, $locale)),
                    SlotKey::isDerived(...),
                ),
            ];

            foreach ($slots as $slot) {
                $variant = $cases->types[(int) SlotKey::base($slot)];
                $like = WiderForms::like($wider, $cases, $slot);

                if ($like !== null && $markup !== null && $this->marked->difference($variant, $like['variant'], $markup) !== null) {
                    $like = null; // the translation has to keep the markup of its own variant
                }

                $result[] = new MissingVariant($group, $slot, $variant, $notes, $keys, $like);
            }
        }

        return $result;
    }

    /**
     * The messages under $node in $locale. A message no provider translated is left out, as if not translated yet,
     * and put into $untranslated: one text must not cost the file.
     *
     * @param array<array-key, TranslationFailedException> $failures by group id
     * @param list<UnwrittenMessage> $untranslated
     * @param list<string> $keys the path to $node
     *
     * @throws TranslatorExceptionInterface
     */
    private function translated(
        StoredNode $node,
        StoredTranslations $stored,
        string $locale,
        Markup|null $markup,
        array $failures,
        array &$untranslated,
        array $keys = [],
    ): FilePathContainer {
        $children = [];

        foreach ($node->children as $value => $child) {
            $path = [...$keys, (string) $value];

            if (!$child->isMessage()) {
                $children[$value] = $this->translated($child, $stored, $locale, $markup, $failures, $untranslated, $path);

                continue;
            }

            $group = $child->group ?? throw new GroupNotFoundException();

            if (isset($failures[$group->id->value])) {
                $untranslated[] = new UnwrittenMessage($path, $locale, $failures[$group->id->value]);

                continue;
            }

            $children[$value] = new Message(
                $this->types($group, $stored, $locale, $markup),
                note: $child->path->note,
                machine: self::machine($group, $stored, $locale),
            );
        }

        return new FilePathContainer(children: $children);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function types(Group $group, StoredTranslations $stored, string $locale, Markup|null $markup): Types
    {
        $types = $this->icu->parse($group->originalPattern);

        if ($group->locale === $locale) {
            return $types;
        }

        $variator = $this->localeVariator->forLocale($this->icu->cases($types)->variator, $locale);
        $variants = [];

        foreach ($this->localeVariator->keys($variator) as $slot) {
            $text = $stored->find($group, $slot, $locale);

            if ($text !== null) {
                $variants[$slot] = $this->icu->parse($text->pattern);
            }
        }

        $cases = new Cases(types: $variants, variator: $variator);
        $message = $this->icu->assemble($cases);

        // the shortest form may share a start tag between variants and leave the end tags in
        // them; then every variant stands whole under its selectors
        return $markup === null || $this->marked->wellFormed($message, $markup)
            ? $message
            : $this->icu->assemble($cases, new TreeCasesAssembler());
    }
}
