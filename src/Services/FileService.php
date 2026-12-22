<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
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
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MarkupFormatterInterface;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\TemplateMergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\TranslatedMessageMapper;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function in_array;
use function is_string;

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
     * @param FormatterInterface[] $formatters
     */
    public function __construct(
        private ReadPathRepositoryInterface $readPaths,
        private WritePathRepositoryInterface $writePaths,
        private ReadGroupRepositoryInterface $readGroups,
        private WriteGroupRepositoryInterface $writeGroups,
        private ReadTranslateRepositoryInterface $readTranslates,
        private TranslationMemory $memory,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
        private TranslatedMessageMapper $mapper,
        private MessageChain $messageChain,
        private array $formatters,
        private LocaleNormalizer $locales = new LocaleNormalizer(),
        private MarkedText $marked = new MarkedText(),
        private FileWriter $writer = new FileWriter(),
    ) {
    }

    private static function markup(FormatterInterface $formatter): Markup|null
    {
        return $formatter instanceof MarkupFormatterInterface ? $formatter->markup() : null;
    }

    /**
     * The context of the file narrowed by that of the message: "checkout / menu".
     */
    private static function context(string|null $file, string|null $message): string|null
    {
        $parts = array_filter([$file, $message], static fn (string|null $part): bool => $part !== null && $part !== '');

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
     * The stored file becomes equal to the source language of $content; the other languages
     * the file holds (an XLIFF target, a String Catalog) are imported as translations.
     *
     * @throws TranslatorExceptionInterface
     */
    public function addFile(string $format, string $name, string $content, string $locale, string|null $context): ImportResult
    {
        $formatter = $this->formatter($format);
        $markup = self::markup($formatter);
        $file = $formatter->parse($content, $locale);
        $sourceLocale = $this->locales->normalize($file->sourceLocale);
        $source = $file->source() ?? throw new SourceLanguageMissingException($file->sourceLocale);
        $result = $this->saveBranch($source, $name, $sourceLocale, $context, null, '', $markup);
        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();

        foreach ($file->translations() as $target => $tree) {
            $result = $result->merge($this->importBranch($tree, $root->id, '', $this->locales->normalize($target), $markup));
        }

        return $result;
    }

    /**
     * The texts of $content become translations of the stored file's messages under the
     * same keys; the messages stay unchanged. A file that also holds its source language
     * (XLIFF, PO) contributes only its translations.
     *
     * @param list<string> $only normalized; the languages to take, every language of the file when empty
     *
     * @throws TranslatorExceptionInterface
     */
    public function importTranslations(string $format, string $name, string $content, string $locale, array $only = [], ImportMode $mode = ImportMode::Manual): ImportResult
    {
        $formatter = $this->formatter($format);
        $file = $formatter->parse($content, $locale);
        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();
        $result = new ImportResult();

        foreach (count($file->trees) > 1 ? $file->translations() : $file->trees as $target => $tree) {
            $target = $this->locales->normalize($target);

            if ($only === [] || in_array($target, $only, true)) {
                $result = $result->merge($this->importBranch($tree, $root->id, '', $target, self::markup($formatter), $mode));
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
     * @return Path[]
     */
    public function getFileBranch(PathId $parentId): array
    {
        return $this->readPaths->listByParentId($parentId);
    }

    public function createEmptyFile(string $fileName): PathId
    {
        return $this->writePaths->create($fileName)->id;
    }

    public function addFilePath(PathId $parentId, string $value): PathId
    {
        return $this->writePaths->create($value, $parentId)->id;
    }

    public function deleteFileBranch(PathId $pathId): void
    {
        $path = $this->readPaths->findById($pathId);

        if ($path !== null) {
            $this->deletePath($path);
        }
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

        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();
        $current = $formatter->parse($base, $this->sourceLocale($root->id) ?? '');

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
        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();
        $locales = array_values(array_unique($locales));
        $languages = $formatter->languages();

        if ($languages !== FileLanguages::All && count($locales) !== 1) {
            throw new UnsupportedLanguagesException($languages, $locales);
        }

        $sourceLocale = $this->sourceLocale($root->id) ?? $locales[0] ?? throw new UnsupportedLanguagesException($languages, $locales);
        $wanted = $languages === FileLanguages::One ? $locales : array_values(array_unique([$sourceLocale, ...$locales]));
        $markup = self::markup($formatter);
        $trees = [];
        $untranslated = [];

        foreach ($wanted as $locale) {
            if ($locale !== $sourceLocale) {
                $items = [];
                $notes = [];
                $keys = [];
                $this->collectVariants($root->id, $locale, $items, $notes, $keys);
                // whole messages first; the variants no provider of them translated go one by one
                $this->messageChain->translate(array_column($items, 'group'), $locale, $notes, $keys, $markup);
                $this->memory->translateMissing($items, $locale, $markup);
            }

            $trees[$locale] = $this->loadBranch($root->id, $locale, $markup, $untranslated);
        }

        return [new TranslationFile($sourceLocale, $trees), $untranslated];
    }

    /**
     * The language the file's messages were written in: that of its first message.
     */
    private function sourceLocale(PathId $pathId): string|null
    {
        foreach ($this->readPaths->listByParentId($pathId) as $path) {
            $locale = $path->groupId === null
                ? $this->sourceLocale($path->id)
                : $this->readGroups->find($path->groupId)?->locale;

            if ($locale !== null) {
                return $locale;
            }
        }

        return null;
    }

    /**
     * @throws FormatNotFoundException
     */
    private function formatter(string $format): FormatterInterface
    {
        return $this->formatters[$format] ?? throw new FormatNotFoundException();
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function saveBranch(
        FilePathContainer $file,
        string $name,
        string $locale,
        string|null $context,
        PathId|null $parentId,
        string $prefix,
        Markup|null $markup,
    ): ImportResult {
        $result = new ImportResult();
        $path = $this->find($name, $parentId);

        if ($path !== null && $path->groupId !== null) {
            $this->deletePath($path); // a message became a branch
            $path = null;
        }

        $path ??= $this->writePaths->create(value: $name, parentId: $parentId);
        $present = [];

        foreach ($file->children as $value => $child) {
            $value = (string) $value;
            $present[$value] = true;

            if ($child instanceof FilePathContainer) {
                $result = $result->merge($this->saveBranch($child, $value, $locale, $context, $path->id, $prefix . $value . '.', $markup));

                continue;
            }

            $reason = $markup === null ? null : $this->malformed($child->types, $markup);

            if ($reason === null) {
                $this->saveMessage($child, $value, $locale, $context, $path->id);
                $result = $result->merge(new ImportResult([$prefix . $value]));
            } else {
                $result = $result->merge(new ImportResult(skipped: [$prefix . $value => $reason])); // the stored message stays
            }
        }

        foreach ($this->readPaths->listByParentId($path->id) as $child) {
            if (!isset($present[$child->value])) {
                $this->deletePath($child); // the key was removed from the file
            }
        }

        return $result;
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function importBranch(
        FilePathContainer $file,
        PathId $parentId,
        string $prefix,
        string $locale,
        Markup|null $markup,
        ImportMode $mode = ImportMode::Manual,
    ): ImportResult {
        $result = new ImportResult();

        foreach ($file->children as $value => $child) {
            $value = (string) $value;
            $key = $prefix . $value;
            $path = $this->readPaths->findChild($value, $parentId);

            if ($child instanceof FilePathContainer) {
                $result = $path === null || $path->groupId !== null
                    ? $result->merge(new ImportResult(skipped: [$key => 'the file has no such object']))
                    : $result->merge($this->importBranch($child, $path->id, $key . '.', $locale, $markup, $mode));

                continue;
            }

            $reason = $path?->groupId === null ? 'the file has no such message' : $this->importMessage(
                $path->groupId,
                $child->types,
                $locale,
                // what the file says of the message decides over the mode: a cleared mark approves
                match ($child->machine) {
                    true => ImportMode::Machine,
                    false => ImportMode::Manual,
                    null => $mode,
                },
                $markup,
            );
            $result = $result->merge($reason === null ? new ImportResult([$key]) : new ImportResult(skipped: [$key => $reason]));
        }

        return $result;
    }

    /**
     * @return string|null why the translation was not stored
     *
     * @throws TranslatorExceptionInterface
     */
    private function importMessage(GroupId $groupId, Types $translation, string $locale, ImportMode $mode, Markup|null $markup): string|null
    {
        $group = $this->readGroups->find($groupId) ?? throw new GroupNotFoundException();

        if ($group->locale === $locale) {
            return 'the message itself is in this language';
        }

        $original = $this->icu->parse($group->originalPattern);
        $slots = $this->mapper->map($original, $translation, $locale);

        if (is_string($slots)) {
            return $slots;
        }

        $variants = $this->icu->cases($original)->types;

        if ($markup !== null) {
            foreach ($slots as $slot => $types) {
                $reason = $this->marked->difference($variants[SlotKey::base((string) $slot)], $types, $markup);

                if ($reason !== null) {
                    return $reason; // nothing of the message is stored
                }
            }
        }

        foreach ($slots as $slot => $types) {
            $slot = (string) $slot; // numeric slot keys come back as int array keys
            $this->memory->import($group, $slot, $types, $locale, $variants[SlotKey::base($slot)], $mode);
        }

        return null;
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

    private function saveMessage(Message $message, string $name, string $locale, string|null $context, PathId $parentId): void
    {
        $original = (string) $message->types;
        $context = self::context($context, $message->context);
        $group = $this->readGroups->findByPattern(originalPattern: $original, context: $context, locale: $locale)
            ?? $this->writeGroups->create(
                originalPattern: $original,
                pattern: (string) $this->icu->cases($message->types)->variator,
                context: $context,
                locale: $locale,
            );
        $path = $this->find($name, $parentId);

        if ($path !== null && $path->groupId?->value === $group->id->value && $path->note === $message->note) {
            return;
        }

        if ($path !== null) {
            $this->deletePath($path); // the message or its note changed, or a branch became a message
        }

        $this->writePaths->create(value: $name, parentId: $parentId, groupId: $group->id, note: $message->note);
    }

    private function find(string $name, PathId|null $parentId): Path|null
    {
        return $parentId === null ? $this->readPaths->findRoot($name) : $this->readPaths->findChild($name, $parentId);
    }

    private function deletePath(Path $path): void
    {
        foreach ($this->readPaths->listByParentId($path->id) as $child) {
            $this->deletePath($child);
        }

        $this->writePaths->delete($path->id);
    }

    /**
     * Variants of every message of the branch that are not in $locale yet, and the notes
     * and names of the messages by group: one message may stand under several keys.
     *
     * @param list<array{group: Group, key: string, variant: Types}> $items
     * @param array<string, list<string>> $notes
     * @param array<string, list<string>> $keys
     * @param list<string> $branch the keys from the root of the file to $pathId
     *
     * @throws TranslatorExceptionInterface
     */
    private function collectVariants(PathId $pathId, string $locale, array &$items, array &$notes, array &$keys, array $branch = []): void
    {
        foreach ($this->readPaths->listByParentId($pathId) as $path) {
            if ($path->groupId === null) {
                $this->collectVariants($path->id, $locale, $items, $notes, $keys, [...$branch, $path->value]);

                continue;
            }

            $group = $this->readGroups->find($path->groupId);

            if ($group === null || $group->locale === $locale) {
                continue; // reported by loadMessage(), or nothing to translate
            }

            if ($path->note !== null && !in_array($path->note, $notes[$group->id->value] ?? [], true)) {
                $notes[$group->id->value][] = $path->note;
            }

            $name = self::name([...$branch, $path->value], $group->originalPattern);

            if ($name !== null) {
                $keys[$group->id->value][] = $name;
            }

            $cases = $this->icu->cases($this->icu->parse($group->originalPattern));

            foreach ($cases->types as $key => $variant) {
                $items[] = ['group' => $group, 'key' => (string) $key, 'variant' => $variant];
            }

            // the plural forms of the language that the message has not, from the variants they come from
            foreach ($this->localeVariator->keys($this->localeVariator->forLocale($cases->variator, $locale)) as $slot) {
                if (SlotKey::isDerived($slot) && isset($cases->types[(int) SlotKey::base($slot)])) {
                    $items[] = ['group' => $group, 'key' => $slot, 'variant' => $cases->types[(int) SlotKey::base($slot)]];
                }
            }
        }
    }

    /**
     * The messages under $pathId in $locale. A message no provider translates is left out, as if not translated
     * yet, and put into $untranslated: one text must not cost the file. (The source is never translated.).
     *
     * @param list<UnwrittenMessage> $untranslated
     * @param list<string> $keys the path to $pathId
     *
     * @throws TranslatorExceptionInterface
     */
    private function loadBranch(PathId $pathId, string $locale, Markup|null $markup, array &$untranslated, array $keys = []): FilePathContainer
    {
        $children = [];

        foreach ($this->readPaths->listByParentId($pathId) as $path) {
            if ($path->groupId === null) {
                $children[$path->value] = $this->loadBranch($path->id, $locale, $markup, $untranslated, [...$keys, $path->value]);

                continue;
            }

            try {
                $children[$path->value] = $this->loadMessage($path, $locale, $markup);
            } catch (TranslationFailedException $exception) {
                $untranslated[] = new UnwrittenMessage([...$keys, $path->value], $locale, $exception);
            }
        }

        return new FilePathContainer(children: $children);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadMessage(Path $path, string $locale, Markup|null $markup): Message
    {
        $group = $path->groupId === null ? null : $this->readGroups->find($path->groupId);

        if ($group === null) {
            throw new GroupNotFoundException();
        }

        return new Message($this->loadTypes($group, $locale, $markup), note: $path->note, machine: $this->machine($group, $locale));
    }

    /**
     * Whether a provider made the message in $locale, or a form of it; null for the message itself.
     */
    private function machine(Group $group, string $locale): bool|null
    {
        if ($group->locale === $locale) {
            return null;
        }

        foreach ($this->readTranslates->groupLinksByKey($group->id, $locale) as $link) {
            if ($link->sourceId !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadTypes(Group $group, string $locale, Markup|null $markup): Types
    {
        $types = $this->icu->parse($group->originalPattern);

        if ($group->locale === $locale) {
            return $types;
        }

        $cases = $this->icu->cases($types);
        $stored = $this->readTranslates->groupListByKey($group->id, $locale);

        foreach ($cases->types as $key => $variant) {
            $key = (string) $key; // variant keys are numeric, repositories take strings
            $stored[$key] ??= $this->memory->variant($group, $key, $variant, $locale, $markup);
        }

        $variator = $this->localeVariator->forLocale($cases->variator, $locale);
        $variants = [];

        foreach ($this->localeVariator->keys($variator) as $slot) {
            foreach (SlotKey::fallbacks($slot) as $fallback) {
                if (isset($stored[$fallback])) {
                    $variants[$slot] = $this->icu->parse($stored[$fallback]->pattern);

                    break;
                }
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
