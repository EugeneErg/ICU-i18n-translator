<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Files;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\FormatCannotMergeException;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnsupportedLanguagesException;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\LocaleNormalizer;
use EugeneErg\IcuI18nTranslator\Markup\MarkedText;
use EugeneErg\IcuI18nTranslator\Markup\Markup;
use EugeneErg\IcuI18nTranslator\MergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Plural\WiderForms;
use EugeneErg\IcuI18nTranslator\TemplateMergingFormatterInterface;
use EugeneErg\IcuI18nTranslator\Translation\IcuMessages;
use EugeneErg\IcuI18nTranslator\Translation\MessageChain;
use EugeneErg\IcuI18nTranslator\Translation\MissingVariant;
use EugeneErg\IcuI18nTranslator\Translation\StoredTranslations;
use EugeneErg\IcuI18nTranslator\Translation\TranslationMemory;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;

use function count;
use function in_array;

/**
 * A stored file goes out in the languages asked for, what is missing translated first.
 *
 * @internal
 */
final readonly class FileExporter
{
    public function __construct(
        private Formatters $formatters,
        private FileTree $trees,
        private TranslationMemory $memory,
        private MessageChain $messageChain,
        private IcuMessages $icu,
        private LocaleVariator $localeVariator,
        private LocaleNormalizer $locales,
        private MarkedText $marked = new MarkedText(),
        private FileWriter $writer = new FileWriter(),
        private WiderForms $widerForms = new WiderForms(),
    ) {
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
     * @param list<string> $locales normalized; one for a format of one language or of a source and
     *                              a target, any number for a format of all languages
     *
     * @throws TranslatorExceptionInterface
     */
    public function getFile(string $format, string $name, array $locales): string
    {
        $formatter = $this->formatters->get($format);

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
        $formatter = $this->formatters->get($format);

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
        $formatter = $this->formatters->get($format);

        if (!$formatter instanceof TemplateMergingFormatterInterface) {
            throw FormatCannotMergeException::withTemplate($format);
        }

        [$file, $untranslated] = $this->translationFile($formatter, $name, $this->baseLocales($formatter, $name, $base, $locales));

        return $this->writer->write($formatter, $file, static fn (TranslationFile $file): string => $formatter->formatOverTemplate($file, $base, $template), $untranslated);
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

        $current = $formatter->parse($base, $this->trees->file($name)->sourceLocale() ?? '');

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

        $sourceLocale = $tree->sourceLocale() ?? $locales[0] ?? throw new UnsupportedLanguagesException($languages, $locales);
        $wanted = $languages === FileLanguages::One ? $locales : array_values(array_unique([$sourceLocale, ...$locales]));
        $markup = Formatters::markup($formatter);
        $stored = $this->memory->open($tree->groups(), $wanted);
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
                machine: $stored->isMachine($group, $locale),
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
