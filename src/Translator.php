<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnknownTranslateKeyException;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Contracts\ICUTypeMergeInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;
use MessageFormatter;

use function array_slice;
use function count;
use function in_array;

readonly class Translator
{
    /**
     * @param TranslatorInterface[] $translators
     * @param FormatterInterface[] $formatters
     */
    public function __construct(
        private ReadGroupRepositoryInterface $readGroupRepository,
        private WriteGroupRepositoryInterface $writeGroupRepository,
        private ReadTranslateRepositoryInterface $readTranslateRepository,
        private WriteTranslateRepositoryInterface $writeTranslateRepository,
        private WriteGroupTranslateRepositoryInterface $writeGroupTranslateRepository,
        private ReadPathRepositoryInterface $readPathRepository,
        private WritePathRepositoryInterface $writePathRepository,
        private Parser $parser,
        private array $translators,
        private array $formatters,
        private LocaleVariator $localeVariator = new LocaleVariator(),
    ) {
    }

    /**
     * @description переводит пользовательский текст
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateText(
        string $text,
        string $toLocale,
        string|null $fromLocale = null,
        string|null $context = null,
    ): string {
        return $this->translateMessage(
            pattern: $this->parser->quote($text),
            values: [],
            toLocale: $toLocale,
            fromLocale: $fromLocale,
            context: $context,
        );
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
        string|null $fromLocale = null,
        string|null $context = null,
    ): string {
        $types = $this->parser->parse($pattern);
        $cases = $this->parser->typesToCases($types);
        // the slot follows the plural rules of the target language; its base key is the variant to translate
        $slot = $this->messageFormat(
            locale: $toLocale,
            pattern: (string) $this->localeVariator->forLocale($cases->variator, $toLocale),
            values: $values,
        );
        $key = SlotKey::base($slot);
        $groupOriginalPattern = (string) $types;
        $groupPattern = (string) $cases->variator;
        $group = $this->readGroupRepository->findByPattern(originalPattern: $groupOriginalPattern, context: $context, locale: $fromLocale);
        // если группа найдена, а исходный язык не задан, берем из группы
        $fromLocale ??= $group->locale ?? null;
        $variant = $cases->types[$key];
        $variantPattern = (string) $variant;

        // если исходный язык неизвестен, значит и группа не найдена
        if ($fromLocale === null) {
            $sourceTranslate = $this->readTranslateRepository->find(pattern: $variantPattern);

            if ($sourceTranslate === null) {
                // если в базе нет такой строки, значит исходный язык можем узнать только из внешних сервисов. Там и переведем
                return $this->translateMessageWithoutOriginalLanguage(
                    originalPattern: $groupOriginalPattern,
                    groupPattern: $groupPattern,
                    context: $context,
                    variant: $variant,
                    variantPattern: $variantPattern,
                    values: $values,
                    toLocale: $toLocale,
                    key: $key,
                );
            }

            // если в базе есть такая строка, берем из неё исходный язык
            $fromLocale = $sourceTranslate->locale;
            $originalGroupTranslateIsEmpty = true;
        } elseif ($group !== null) {
            // если исходный язык задан и есть группа, то возможно есть и перевод (своего слота или того, на который он опирается)
            $result = $this->findSlotTranslate(groupId: $group->id, slot: $slot, locale: $toLocale);

            if ($result !== null) {
                // если перевод есть, возвращаем его
                return $this->messageFormat(locale: $toLocale, pattern: $result->pattern, values: $values);
            }

            $sourceTranslate = $this->readTranslateRepository->findByGroup(groupId: $group->id, key: $key, locale: $fromLocale);
            $originalGroupTranslateIsEmpty = $sourceTranslate === null;
        } else {
            $originalGroupTranslateIsEmpty = true;
        }

        $group ??= $this->writeGroupRepository->create(
            originalPattern: $groupOriginalPattern,
            pattern: $groupPattern,
            context: $context,
            locale: $fromLocale,
        );
        $sourceTranslate ??= $this->readTranslateRepository->find(pattern: $variantPattern, locale: $fromLocale)
            ?? $this->writeTranslateRepository->create(pattern: $variantPattern, locale: $fromLocale);

        if ($originalGroupTranslateIsEmpty) {
            $this->writeGroupTranslateRepository->create(
                groupId: $group->id,
                translateId: $sourceTranslate->id,
                key: $key,
            );
        }

        $translate = $this->translate(
            variant: $variant,
            fromLocale: $fromLocale,
            toLocale: $toLocale,
            key: $key,
            context: $context,
            groupId: $group->id,
            sourceId: $sourceTranslate->id,
        );

        return $this->messageFormat($toLocale, $translate->pattern, $values);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function addFile(string $format, string $name, string $content, string $locale, string|null $context = null): void
    {
        if (!isset($this->formatters[$format])) {
            throw new FormatNotFoundException();
        }

        $file = $this->formatters[$format]->parse($content);
        $this->saveFile($file, $name, $locale, $context);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function getFile(string $format, string $name, string $locale): string
    {
        if (!isset($this->formatters[$format])) {
            throw new FormatNotFoundException();
        }

        $file = $this->loadFile($name, $locale);

        if ($file === null) {
            throw new FileNotFoundException();
        }

        return $this->formatters[$format]->format($file);
    }

    /**
     * @return Group[]
     */
    public function getGroups(int $pageSize, int $page = 1): array
    {
        return $this->readGroupRepository->list(($page - 1) * $pageSize, $pageSize);
    }

    /**
     * @return array<array-key, DataTransferObjects\Translate> slot key => translate (numeric keys become int)
     *
     * @throws TranslatorExceptionInterface
     */
    public function getTranslates(GroupId $groupId, string $locale): array
    {
        $group = $this->readGroupRepository->find($groupId);

        if ($group === null) {
            throw new GroupNotFoundException();
        }

        $translates = $this->readTranslateRepository->groupListByKey($groupId, $locale);
        $types = $this->parser->parse($group->originalPattern);
        $variants = $types->getAllVariants();
        $result = [];

        foreach ($variants as $key => $variant) {
            $result[(string) $key] = new DataTransferObjects\Translate(
                cases: $variant->cases,
                pattern: $translates[$key]->pattern ?? null,
            );
        }

        // slots for plural forms of the language that the message does not have
        foreach ($this->slotKeys($types, $locale) as $slot) {
            if (!SlotKey::isDerived($slot)) {
                continue;
            }

            $cases = $variants[(int) SlotKey::base($slot)]->cases ?? [];

            foreach (SlotKey::parts($slot) as [$type, $variable, $category]) {
                $cases[$type][$variable] = $category;
            }

            $inheritedFrom = null;

            foreach (array_slice(SlotKey::fallbacks($slot), 1) as $fallback) {
                // a variant is always usable (it is translated on demand), a derived slot only when filled
                if (isset($translates[$fallback]) || !SlotKey::isDerived($fallback)) {
                    $inheritedFrom = $fallback;

                    break;
                }
            }

            $result[$slot] = new DataTransferObjects\Translate(
                cases: $cases,
                pattern: $translates[$slot]->pattern ?? null,
                inheritedFrom: $inheritedFrom,
                needsReview: !isset($translates[$slot]),
            );
        }

        return $result;
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function setTranslate(GroupId $groupId, string $key, string $locale, string $pattern): Translate
    {
        $group = $this->readGroupRepository->find($groupId);

        if ($group === null) {
            throw new GroupNotFoundException();
        }

        if (!in_array($key, $this->slotKeys($this->parser->parse($group->originalPattern), $locale), true)) {
            throw new UnknownTranslateKeyException($key, $locale);
        }

        $types = $this->parser->parse($pattern);
        $cases = $this->parser->typesToCases($types);

        if (count($cases->types) !== 1) {
            throw new IncorrectTransferPatternException();
        }

        $pattern = (string) $cases->types[0];
        $newGroupTranslate = $this->readTranslateRepository->find($pattern, $locale)
            ?? $this->writeTranslateRepository->create($pattern, $locale);
        $this->writeGroupTranslateRepository->deleteByGroupId($groupId, $key, $locale);
        $this->writeGroupTranslateRepository->create($groupId, $newGroupTranslate->id, $key);

        return $newGroupTranslate;
    }

    public function deleteTranslateFromGroup(GroupId $groupId, string $key, string $locale): void
    {
        $this->writeGroupTranslateRepository->deleteByGroupId($groupId, $key, $locale);
    }

    public function deleteTranslate(TranslateId $translateId): void
    {
        $this->writeTranslateRepository->delete($translateId);
    }

    public function findFile(string $fileName): Path|null
    {
        return $this->readPathRepository->findRoot($fileName);
    }

    /**
     * @return Path[]
     */
    public function getFiles(int $pageSize, int $page = 1): array
    {
        return $this->readPathRepository->listRoot(offset: ($page - 1) * $pageSize, limit: $pageSize);
    }

    /**
     * @return Path[]
     */
    public function getFileBranch(PathId $parentId): array
    {
        return $this->readPathRepository->listByParentId($parentId);
    }

    public function createEmptyFile(string $fileName): PathId
    {
        return $this->writePathRepository->create($fileName)->id;
    }

    public function addFilePath(PathId $parentId, string $value): PathId
    {
        return $this->writePathRepository->create($value, $parentId)->id;
    }

    public function deleteFileBranch(PathId $pathId): void
    {
        $path = $this->readPathRepository->findById($pathId);

        if ($path === null) {
            return;
        }

        $this->deletePath($path);
    }

    private function deletePath(Path $path): void
    {
        $children = $this->readPathRepository->listByParentId($path->id);

        foreach ($children as $child) {
            $this->deletePath($child);
        }

        $this->writePathRepository->delete($path->id);
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    private function messageFormat(string $locale, string $pattern, array $values): string
    {
        $messageFormater = MessageFormatter::create(locale: $locale, pattern: $pattern);
        $result = $messageFormater->format(values: $values);

        if ($result === false) {
            throw new IncorrectTransferPatternException(message: $messageFormater->getErrorMessage(), code: $messageFormater->getErrorCode());
        }

        return $result;
    }

    /**
     * @param array<string, scalar> $values
     *
     * @throws TranslatorExceptionInterface
     */
    private function translateMessageWithoutOriginalLanguage(
        string $originalPattern,
        string $groupPattern,
        string|null $context,
        Types $variant,
        string $variantPattern,
        array $values,
        string $toLocale,
        string $key,
    ): string {
        foreach ($this->translators as $translator) {
            if (!$translator->canTranslate($toLocale)) {
                continue;
            }

            $translatedVariant = $this->prepare($variant, static function (array $pattern) use (
                $translator,
                &$fromLocale,
                $context,
                $toLocale,
            ) {
                $result = $translator->translateWithDetect(
                    pattern: $pattern,
                    toLocale: $toLocale,
                    context: $context,
                );
                $fromLocale = $result->locale;

                return $result->pattern;
            });

            /** @var string $fromLocale */
            $group = $this->writeGroupRepository->create(
                originalPattern: $originalPattern,
                pattern: $groupPattern,
                context: $context,
                locale: $fromLocale,
            );
            $sourceTranslate = $this->writeTranslateRepository->create(pattern: $variantPattern, locale: $fromLocale);
            $translatedVariantPattern = (string) $translatedVariant;
            $translate = $this->readTranslateRepository->find(pattern: $translatedVariantPattern, locale: $toLocale)
                ?? $this->writeTranslateRepository->create(
                    pattern: $translatedVariantPattern,
                    locale: $toLocale,
                );
            $this->writeGroupTranslateRepository->create(
                groupId: $group->id,
                translateId: $translate->id,
                key: $key,
                sourceId: $sourceTranslate->id,
            );

            return $this->messageFormat($toLocale, $translatedVariantPattern, $values);
        }

        throw new UnexpectedTranslateDirectionException();
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function translate(
        Types $variant,
        string $fromLocale,
        string $toLocale,
        string $key,
        string|null $context,
        GroupId $groupId,
        TranslateId $sourceId,
    ): Translate {
        foreach ($this->translators as $translator) {
            if (!$translator->canTranslate($toLocale, $fromLocale)) {
                continue;
            }

            $translatedVariant = $this->prepare($variant, static fn (array $pattern) => $translator->translate(
                pattern: $pattern,
                fromLocale: $fromLocale,
                toLocale: $toLocale,
                context: $context,
            ));
            $translatedVariantPattern = (string) $translatedVariant;
            $result = $this->readTranslateRepository->find(pattern: $translatedVariantPattern, locale: $toLocale)
                ?? $this->writeTranslateRepository->create(
                    pattern: $translatedVariantPattern,
                    locale: $toLocale,
                );
            $this->writeGroupTranslateRepository->create(
                groupId: $groupId,
                translateId: $result->id,
                key: $key,
                sourceId: $sourceId,
            );

            return $result;
        }

        throw new UnexpectedTranslateDirectionException();
    }

    /**
     * @param callable(array<string|Variable> $patterns): array<string|Variable> $translate
     *
     * @throws TranslatorExceptionInterface
     */
    private function prepare(Types $types, callable $translate): Types
    {
        $stringAndVariables = [];
        $text = '';

        /** @var ICUTypeInterface[] $variableTypes */
        $variableTypes = [];
        $i = 0;

        foreach ($types->types as $type) {
            if ($type instanceof ICUTypeMergeInterface) {
                $text .= $this->messageFormat('EN', (string) $type, []);
            } else {
                if ($text !== '') {
                    $stringAndVariables[] = $text;
                    $text = '';
                }

                $stringAndVariables[] = new Variable($i);
                $variableTypes[$i] = $type;
                ++$i;
            }
        }

        if ($text !== '') {
            $stringAndVariables[] = $text;
        }

        $stringAndVariables = $translate($stringAndVariables);

        /** @var ICUTypeInterface[] $result */
        $result = [];

        foreach ($stringAndVariables as $item) {
            if ($item instanceof Variable) {
                $result[] = $variableTypes[$item->value];
            } else {
                array_push($result, ...$this->parser->parse($this->parser->quote($item))->types);
            }
        }

        return new Types($result);
    }

    /**
     * Translation of a slot, or of the nearest slot it falls back to.
     */
    private function findSlotTranslate(GroupId $groupId, string $slot, string $locale): Translate|null
    {
        foreach (SlotKey::fallbacks($slot) as $key) {
            $translate = $this->readTranslateRepository->findByGroup(groupId: $groupId, key: $key, locale: $locale);

            if ($translate !== null) {
                return $translate;
            }
        }

        return null;
    }

    /**
     * All slot keys of a message for a language: its variants plus derived plural forms.
     *
     * @return list<string>
     */
    private function slotKeys(Types $types, string $locale): array
    {
        $cases = $this->parser->typesToCases($types);

        return $this->localeVariator->keys($this->localeVariator->forLocale($cases->variator, $locale));
    }

    private function saveFile(
        FilePathContainer $file,
        string $name,
        string $locale,
        string|null $context,
        PathId|null $parentId = null,
    ): void {
        $path = $parentId === null
            ? $this->readPathRepository->findRoot($name)
            : $this->readPathRepository->findChild($name, $parentId);
        $path ??= $this->writePathRepository->create(
            value: $name,
            parentId: $parentId,
        );

        foreach ($file->children as $value => $child) {
            if ($child instanceof FilePathContainer) {
                $this->saveFile($child, (string) $value, $locale, $context, $path->id);
            } elseif ($child instanceof Types) {
                $this->saveGroup($child, (string) $value, $locale, $context, $path->id);
            } else {
                $this->saveGroup($this->parser->parse($this->parser->quote($child)), (string) $value, $locale, $context, $path->id);
            }
        }
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadFile(string $name, string $locale): FilePathContainer|null
    {
        $path = $this->readPathRepository->findRoot($name);

        return $path === null ? null : $this->makeChildren($path->id, $locale);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function loadPath(Path $path, string $locale): Types|FilePathContainer
    {
        if ($path->groupId === null) {
            return $this->makeChildren($path->id, $locale);
        }

        $group = $this->readGroupRepository->find($path->groupId);

        if ($group === null) {
            throw new GroupNotFoundException();
        }

        $types = $this->parser->parse($group->originalPattern);

        if ($group->locale === $locale) {
            return $types;
        }

        $cases = $this->parser->typesToCases($types);
        $result = $this->readTranslateRepository->groupListByKey($group->id, $locale);
        $needKeys = array_values(array_diff(array_map('strval', array_keys($cases->types)), array_map('strval', array_keys($result))));
        $sources = $needKeys === []
            ? []
            : $this->readTranslateRepository->keysListByKey($group->id, $group->locale, $needKeys);

        foreach ($cases->types as $key => $variant) {
            $key = (string) $key; // variant keys are numeric, repositories take strings

            if (!isset($result[$key])) {
                if (isset($sources[$key])) {
                    $source = $sources[$key];
                } else {
                    $stringVariant = (string) $variant;
                    $source = $this->readTranslateRepository->find($stringVariant, $group->locale)
                        ?? $this->writeTranslateRepository->create($stringVariant, $group->locale);
                    $this->writeGroupTranslateRepository->create($group->id, $source->id, $key);
                }

                $result[$key] = $this->translate(
                    variant: $variant,
                    fromLocale: $group->locale,
                    toLocale: $locale,
                    key: $key,
                    context: $group->context,
                    groupId: $group->id,
                    sourceId: $source->id,
                );
            }
        }

        $variator = $this->localeVariator->forLocale($cases->variator, $locale);
        $translateVariants = [];

        foreach ($this->localeVariator->keys($variator) as $slot) {
            foreach (SlotKey::fallbacks($slot) as $fallback) {
                if (isset($result[$fallback])) {
                    $translateVariants[$slot] = $this->parser->parse($result[$fallback]->pattern);

                    break;
                }
            }
        }

        return $this->parser->casesToTypes(new Cases(
            types: $translateVariants,
            variator: $variator,
        ));
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    private function makeChildren(PathId $pathId, string $locale): FilePathContainer
    {
        $children = [];
        $paths = $this->readPathRepository->listByParentId($pathId);

        foreach ($paths as $path) {
            $children[$path->value] = $this->loadPath($path, $locale);
        }

        return new FilePathContainer(children: $children);
    }

    private function saveGroup(Types $pattern, string $name, string $locale, string|null $context, PathId $parentId): void
    {
        $path = $this->readPathRepository->findChild($name, $parentId);

        if ($path !== null && $path->groupId === null) {
            $this->deleteBranch($path->id);
            $path = null;
        }

        if ($path === null) {
            $patternString = (string) $pattern;
            $group = $this->readGroupRepository->findByPattern(originalPattern: $patternString, context: $context, locale: $locale);

            if ($group === null) {
                $cases = $this->parser->typesToCases($pattern);
                $groupPattern = (string) $cases->variator;
                $group = $this->writeGroupRepository->create(
                    originalPattern: $patternString,
                    pattern: $groupPattern,
                    context: $context,
                    locale: $locale,
                );
            }

            $this->writePathRepository->create(
                value: $name,
                parentId: $parentId,
                groupId: $group->id,
            );
        }
    }

    private function deleteBranch(PathId $parentId): void
    {
        $children = $this->readPathRepository->listByParentId($parentId);

        foreach ($children as $child) {
            if ($child->groupId !== null) {
                $this->deleteGroup($child->groupId);
            }

            $this->deleteBranch($child->id);
            $this->writePathRepository->delete($child->id);
        }
    }

    private function deleteGroup(GroupId $groupId): void
    {
        $this->writeGroupTranslateRepository->deleteByGroupId($groupId);
        $this->writeGroupRepository->delete($groupId);
    }
}
