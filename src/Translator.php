<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Translate as TranslateView;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Entities\Path;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Files\FileExporter;
use EugeneErg\IcuI18nTranslator\Files\FileTree;
use EugeneErg\IcuI18nTranslator\Files\Formatters;
use EugeneErg\IcuI18nTranslator\Files\SourceImporter;
use EugeneErg\IcuI18nTranslator\Files\StoredFiles;
use EugeneErg\IcuI18nTranslator\Files\TranslationImporter;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Repositories\NoTransaction;
use EugeneErg\IcuI18nTranslator\Repositories\ReadGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadPathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\TransactionInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WritePathRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Services\CatalogService;
use EugeneErg\IcuI18nTranslator\Services\MessageService;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\IcuI18nTranslator\Translation\Links;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\ProviderChain;
use EugeneErg\IcuI18nTranslator\Translation\TranslatedMessageMapper;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\IcuI18nTranslator\Translation\VariantTranslator;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\PathId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;
use EugeneErg\ICUMessageFormatParser\Parser;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Entry point of the library: wires the services together over your repositories,
 * translation providers and file formatters.
 *
 * - {@see MessageService}: translating and formatting messages
 * - {@see SourceImporter}, {@see TranslationImporter}: localization files coming in
 * - {@see FileExporter}: localization files going out
 * - {@see StoredFiles}: the files in the storage
 * - {@see CatalogService}: browsing and editing stored translations
 */
readonly class Translator
{
    private MessageService $messages;

    private SourceImporter $sources;

    private TranslationImporter $translations;

    private FileExporter $exporter;

    private StoredFiles $files;

    private CatalogService $catalog;

    private LocaleNormalizer $locales;

    /**
     * @param array<MessageTranslatorInterface|TranslatorInterface> $translators providers, tried in order;
     *                                                                           messages go to MessageTranslatorInterface first
     * @param FormatterInterface[] $formatters file formats by name
     * @param Glossary $glossary names that stay as they are, and terms with a translation of their own
     * @param TransactionInterface $transaction of the database the repositories write to; without one, a process that
     *                                          stops while it writes can lose translations
     * @param LoggerInterface $logger gets a warning when a provider fails (a wrong key, a service that is down), though the
     *                                next one translates
     */
    public function __construct(
        ReadGroupRepositoryInterface $readGroupRepository,
        WriteGroupRepositoryInterface $writeGroupRepository,
        ReadTranslateRepositoryInterface $readTranslateRepository,
        WriteTranslateRepositoryInterface $writeTranslateRepository,
        WriteGroupTranslateRepositoryInterface $writeGroupTranslateRepository,
        ReadPathRepositoryInterface $readPathRepository,
        WritePathRepositoryInterface $writePathRepository,
        Parser $parser,
        array $translators,
        array $formatters,
        LocaleVariator $localeVariator = new LocaleVariator(),
        Glossary $glossary = new Glossary(),
        TransactionInterface $transaction = new NoTransaction(),
        LoggerInterface $logger = new NullLogger(),
    ) {
        $this->locales = new LocaleNormalizer();
        $icu = new IcuMessages($parser);
        $texts = new ProviderChain(array_values(array_filter($translators, static fn (object $provider): bool => $provider instanceof TranslatorInterface)), $logger);
        $variantTranslator = new VariantTranslator(
            $texts,
            $icu,
            glossary: $glossary,
        );
        $links = new Links($readTranslateRepository, $writeGroupTranslateRepository, $transaction);
        $memory = new TranslationMemory($readTranslateRepository, $writeTranslateRepository, $links, $variantTranslator);
        $mapper = new TranslatedMessageMapper($parser, $localeVariator);
        $messageChain = new MessageChain(
            array_values(array_filter($translators, static fn (object $provider): bool => $provider instanceof MessageTranslatorInterface)),
            $mapper,
            $icu,
            glossary: $glossary,
            texts: $texts,
            localeVariator: $localeVariator,
            logger: $logger,
        );

        $this->messages = new MessageService(
            $readGroupRepository,
            $writeGroupRepository,
            $readTranslateRepository,
            $memory,
            $messageChain,
            $variantTranslator,
            $icu,
            $localeVariator,
        );
        $trees = new FileTree($readPathRepository, $writePathRepository, $readGroupRepository, $transaction);
        $formats = new Formatters($formatters);
        $this->translations = new TranslationImporter($formats, $trees, $readGroupRepository, $readTranslateRepository, $memory, $mapper, $icu, $this->locales);
        $this->sources = new SourceImporter($formats, $trees, $readGroupRepository, $writeGroupRepository, $this->translations, $icu, $this->locales);
        $this->exporter = new FileExporter($formats, $trees, $memory, $messageChain, $icu, $localeVariator, $this->locales);
        $this->files = new StoredFiles($trees, $readPathRepository, $writePathRepository, $memory, $icu);
        $this->catalog = new CatalogService(
            $readGroupRepository,
            $writeTranslateRepository,
            $links,
            $memory,
            $icu,
            $localeVariator,
        );
    }

    /**
     * Translates plain text (braces and apostrophes are literal).
     *
     * @throws TranslatorExceptionInterface
     */
    public function translateText(string $text, string $toLocale, string|null $fromLocale = null, string|null $context = null): string
    {
        return $this->messages->translateText($text, $this->locales->normalize($toLocale), $this->locales->normalizeNullable($fromLocale), $context);
    }

    /**
     * Formats an ICU message in $toLocale, translating the needed variant if it is not stored yet.
     *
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
        return $this->messages->translateMessage(
            $pattern,
            $values,
            $this->locales->normalize($toLocale),
            $this->locales->normalizeNullable($fromLocale),
            $context,
        );
    }

    /**
     * The stored file becomes equal to $content: the messages of its source language ($locale
     * for a file in one language; formats such as XLIFF name it themselves). Other languages
     * the file holds are imported as translations.
     *
     * A context tells apart the same text with two meanings: "Open" of a menu and "Open" of an order. Each context of
     * a text has a translation of its own.
     *
     * @param string|null $context of the whole file
     * @param array<array-key, string> $contexts of some of its messages, by key: ["status.*" => "state of an order"]; "*"
     *                                           is any part of a key, and the first that fits counts. For formats that
     *                                           cannot say it themselves (PHP arrays, JSON)
     *
     * @throws TranslatorExceptionInterface
     */
    public function addFile(
        string $format,
        string $name,
        string $content,
        string $locale,
        string|null $context = null,
        array $contexts = [],
    ): ImportResult {
        return $this->sources->addFile($format, $name, $content, $this->locales->normalize($locale), $context, $contexts);
    }

    /**
     * $content is a translation of the stored file into $locale (an XLIFF or PO file names its
     * languages itself): its texts become translations of the messages under the same keys,
     * plural forms of the language included, and the messages stay unchanged.
     *
     * @param list<string> $only the languages to take from a file of several (a String Catalog); all when empty
     * @param ImportMode $mode who the texts are from: a person (approves even the same text), a person where
     *                         they differ from the stored ones (a written file read back), or a machine
     * @param list<string> $except keys (joined with dots) to leave as they are stored
     *
     * @throws TranslatorExceptionInterface
     */
    public function importTranslations(
        string $format,
        string $name,
        string $content,
        string $locale,
        array $only = [],
        ImportMode $mode = ImportMode::Manual,
        array $except = [],
    ): ImportResult {
        return $this->translations->importTranslations(
            $format,
            $name,
            $content,
            $this->locales->normalize($locale),
            array_map($this->locales->normalize(...), $only),
            $mode,
            $except,
        );
    }

    /**
     * The file in $locales: one language for most formats (a source-and-target format adds the
     * source itself), any number for a format that holds all languages.
     *
     * A translation the format cannot write is left out, as if it were not translated yet: the file without it
     * comes in UnwritableMessagesException::$content, with what was left out and why.
     *
     * @throws TranslatorExceptionInterface
     */
    public function getFile(string $format, string $name, string ...$locales): string
    {
        return $this->exporter->getFile($format, $name, array_values(array_map($this->locales->normalize(...), $locales)));
    }

    /**
     * $base, the file as it is now (read from the project), with the stored texts written into it:
     * comments, states, other languages and strings the translator does not store stay as they are.
     * Without $locales, the languages $base holds are updated. Formats that only write files from
     * scratch throw FormatCannotMergeException.
     *
     * A translation the format cannot write is left out, as if it were not translated yet: the file without it
     * comes in UnwritableMessagesException::$content, with what was left out and why.
     *
     * @throws TranslatorExceptionInterface
     */
    public function updateFile(string $format, string $name, string $base, string ...$locales): string
    {
        return $this->exporter->updateFile($format, $name, $base, array_values(array_map($this->locales->normalize(...), $locales)));
    }

    /**
     * $base brought up to date with $template, a file the format makes it from (a gettext .pot), as msgmerge
     * does, with the stored texts written into it: the messages and what the template says of each come from
     * $template, what only $base says (its header, a translator's comments) stays. Formats without templates
     * throw FormatCannotMergeException.
     *
     * A translation the format cannot write is left out, as if it were not translated yet: the file without it
     * comes in UnwritableMessagesException::$content, with what was left out and why.
     *
     * @throws TranslatorExceptionInterface
     */
    public function updateFileFromTemplate(string $format, string $name, string $base, string $template, string ...$locales): string
    {
        return $this->exporter->updateFileFromTemplate($format, $name, $base, $template, array_values(array_map($this->locales->normalize(...), $locales)));
    }

    /**
     * @return Group[]
     *
     * @throws TranslatorExceptionInterface
     */
    public function getGroups(int $pageSize, int $page = 1): array
    {
        return $this->catalog->getGroups($pageSize, $page);
    }

    /**
     * @return array<array-key, TranslateView> slot key => translate (numeric keys become int)
     *
     * @throws TranslatorExceptionInterface
     */
    public function getTranslates(GroupId $groupId, string $locale): array
    {
        return $this->catalog->getTranslates($groupId, $this->locales->normalize($locale));
    }

    /**
     * A person's translation of a slot of the message ("0", "1@plural:count=few", as getTranslates() names them).
     *
     * @throws TranslatorExceptionInterface the pattern is not one variant of a message, or has an argument the message has not
     */
    public function setTranslate(GroupId $groupId, string $key, string $locale, string $pattern): Translate
    {
        return $this->catalog->setTranslate($groupId, $key, $this->locales->normalize($locale), $pattern);
    }

    /**
     * @throws TranslatorExceptionInterface
     */
    public function deleteTranslateFromGroup(GroupId $groupId, string $key, string $locale): void
    {
        $this->catalog->deleteTranslateFromGroup($groupId, $key, $this->locales->normalize($locale));
    }

    /**
     * Approves machine translations into $locale: they become a person's, their texts stay.
     * Of one group, or of every group when $groupId is null; of one slot when $key is given
     * ("0", "1@plural:count=few", as getTranslates() names them). Approved translations are
     * no longer removed by deleteMachineTranslations().
     *
     * @return int number of approved translations
     *
     * @throws TranslatorExceptionInterface
     */
    public function approveMachineTranslations(GroupId|null $groupId, string $locale, string|null $key = null): int
    {
        return $this->catalog->approveMachineTranslations($groupId, $this->locales->normalize($locale), $key);
    }

    /**
     * Removes machine translations into $locale of one group, or of every group when
     * $groupId is null; translations written or imported by people stay. The removed
     * ones are translated again when requested.
     *
     * @return int number of removed translations
     *
     * @throws TranslatorExceptionInterface
     */
    public function deleteMachineTranslations(GroupId|null $groupId, string $locale): int
    {
        return $this->catalog->deleteMachineTranslations($groupId, $this->locales->normalize($locale));
    }

    /**
     * Removes machine translations of a file into $locale: of the messages that have one of $words in their text, in
     * any case, or of all without $words. After a change of the glossary, say: the removed ones are translated again
     * when requested, those of people stay.
     *
     * @param list<string> $words
     *
     * @return int number of removed translations
     *
     * @throws TranslatorExceptionInterface
     */
    public function deleteMachineTranslationsOfFile(string $name, string $locale, array $words = []): int
    {
        return $this->files->deleteMachineTranslations($name, $this->locales->normalize($locale), $words);
    }

    public function deleteTranslate(TranslateId $translateId): void
    {
        $this->catalog->deleteTranslate($translateId);
    }

    /**
     * The keys of a file (joined with dots) whose text in $locale a provider made, a form of it included, and no
     * person has approved: what to review.
     *
     * @return list<string> in the order of the file
     *
     * @throws TranslatorExceptionInterface
     */
    public function getMachineKeys(string $name, string $locale): array
    {
        return $this->files->machineKeys($name, $this->locales->normalize($locale));
    }

    public function findFile(string $fileName): Path|null
    {
        return $this->files->findFile($fileName);
    }

    /**
     * @return Path[]
     *
     * @throws TranslatorExceptionInterface
     */
    public function getFiles(int $pageSize, int $page = 1): array
    {
        return $this->files->getFiles($pageSize, $page);
    }

    /**
     * @return Path[]
     */
    public function getFileBranch(PathId $parentId): array
    {
        return $this->files->getFileBranch($parentId);
    }

    public function createEmptyFile(string $fileName): PathId
    {
        return $this->files->createEmptyFile($fileName);
    }

    public function addFilePath(PathId $parentId, string $value): PathId
    {
        return $this->files->addFilePath($parentId, $value);
    }

    public function deleteFileBranch(PathId $pathId): void
    {
        $this->files->deleteFileBranch($pathId);
    }
}
