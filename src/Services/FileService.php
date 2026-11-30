<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\InvalidPaginationException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Translation\TranslatedMessageMapper;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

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
        private array $formatters,
    ) {
    }

    /**
     * Without $asTranslation the stored file becomes equal to $content (messages in $locale).
     * With it the file is a translation: its texts are stored as $locale translations of the
     * messages under the same keys, the messages themselves stay unchanged.
     *
     * @throws TranslatorExceptionInterface
     */
    public function addFile(string $format, string $name, string $content, string $locale, string|null $context, bool $asTranslation): ImportResult
    {
        $file = $this->formatter($format)->parse($content);

        if (!$asTranslation) {
            return $this->saveBranch($file, $name, $locale, $context, null, '');
        }

        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();

        return $this->importBranch($file, $root->id, '', $locale);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function getFile(string $format, string $name, string $locale): string
    {
        $formatter = $this->formatter($format);
        $root = $this->readPaths->findRoot($name) ?? throw new FileNotFoundException();
        $items = [];
        $this->collectVariants($root->id, $locale, $items);
        $this->memory->translateMissing($items, $locale);

        return $formatter->format($this->loadBranch($root->id, $locale));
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
     * @throws FormatNotFoundException
     */
    private function formatter(string $format): FormatterInterface
    {
        return $this->formatters[$format] ?? throw new FormatNotFoundException();
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function saveBranch(FilePathContainer $file, string $name, string $locale, string|null $context, PathId|null $parentId, string $prefix): ImportResult
    {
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
                $result = $result->merge($this->saveBranch($child, $value, $locale, $context, $path->id, $prefix . $value . '.'));
            } else {
                $this->saveMessage($this->message($child), $value, $locale, $context, $path->id);
                $result = $result->merge(new ImportResult([$prefix . $value]));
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
    private function importBranch(FilePathContainer $file, PathId $parentId, string $prefix, string $locale): ImportResult
    {
        $result = new ImportResult();

        foreach ($file->children as $value => $child) {
            $value = (string) $value;
            $key = $prefix . $value;
            $path = $this->readPaths->findChild($value, $parentId);

            if ($child instanceof FilePathContainer) {
                $result = $path === null || $path->groupId !== null
                    ? $result->merge(new ImportResult(skipped: [$key => 'the file has no such object']))
                    : $result->merge($this->importBranch($child, $path->id, $key . '.', $locale));

                continue;
            }

            $reason = $path?->groupId === null ? 'the file has no such message' : $this->importMessage($path->groupId, $this->message($child), $locale);
            $result = $result->merge($reason === null ? new ImportResult([$key]) : new ImportResult(skipped: [$key => $reason]));
        }

        return $result;
    }

    /**
     * @return string|null why the translation was not stored
     *
     * @throws TranslatorExceptionInterface
     */
    private function importMessage(GroupId $groupId, Types $translation, string $locale): string|null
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

        foreach ($slots as $slot => $types) {
            $slot = (string) $slot; // numeric slot keys come back as int array keys
            $this->memory->replace($group, $slot, $types, $locale, $variants[SlotKey::base($slot)]);
        }

        return null;
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function message(string|Types $child): Types
    {
        return $child instanceof Types ? $child : $this->icu->parse($this->icu->quote($child));
    }

    private function saveMessage(Types $message, string $name, string $locale, string|null $context, PathId $parentId): void
    {
        $original = (string) $message;
        $group = $this->readGroups->findByPattern(originalPattern: $original, context: $context, locale: $locale)
            ?? $this->writeGroups->create(
                originalPattern: $original,
                pattern: (string) $this->icu->cases($message)->variator,
                context: $context,
                locale: $locale,
            );
        $path = $this->find($name, $parentId);

        if ($path !== null && $path->groupId?->value === $group->id->value) {
            return;
        }

        if ($path !== null) {
            $this->deletePath($path); // the message changed, or a branch became a message
        }

        $this->writePaths->create(value: $name, parentId: $parentId, groupId: $group->id);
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
     * Variants of every message of the branch that are not in $locale yet.
     *
     * @param list<array{group: Group, key: string, variant: Types}> $items
     *
     * @throws TranslatorExceptionInterface
     */
    private function collectVariants(PathId $pathId, string $locale, array &$items): void
    {
        foreach ($this->readPaths->listByParentId($pathId) as $path) {
            if ($path->groupId === null) {
                $this->collectVariants($path->id, $locale, $items);

                continue;
            }

            $group = $this->readGroups->find($path->groupId);

            if ($group === null || $group->locale === $locale) {
                continue; // reported by loadMessage(), or nothing to translate
            }

            foreach ($this->icu->cases($this->icu->parse($group->originalPattern))->types as $key => $variant) {
                $items[] = ['group' => $group, 'key' => (string) $key, 'variant' => $variant];
            }
        }
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadBranch(PathId $pathId, string $locale): FilePathContainer
    {
        $children = [];

        foreach ($this->readPaths->listByParentId($pathId) as $path) {
            $children[$path->value] = $path->groupId === null
                ? $this->loadBranch($path->id, $locale)
                : $this->loadMessage($path, $locale);
        }

        return new FilePathContainer(children: $children);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadMessage(Path $path, string $locale): Types
    {
        $group = $path->groupId === null ? null : $this->readGroups->find($path->groupId);

        if ($group === null) {
            throw new GroupNotFoundException();
        }

        $types = $this->icu->parse($group->originalPattern);

        if ($group->locale === $locale) {
            return $types;
        }

        $cases = $this->icu->cases($types);
        $stored = $this->readTranslates->groupListByKey($group->id, $locale);

        foreach ($cases->types as $key => $variant) {
            $key = (string) $key; // variant keys are numeric, repositories take strings
            $stored[$key] ??= $this->memory->variant($group, $key, $variant, $locale);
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

        return $this->icu->assemble(new Cases(types: $variants, variator: $variator));
    }
}
