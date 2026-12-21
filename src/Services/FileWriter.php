<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use Closure;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnwritableMessagesException;
use EugeneErg\IcuI18nTranslator\FormatterInterface;

use function array_slice;

/**
 * A file written by its formatter, or without the translations the formatter cannot write — and without those no
 * provider made, left out before (FileService).
 *
 * A formatter fails for the whole file when one message has no form in it. Then each translation is written
 * alone, in a file of its own, to find those that fail; the file is written without them, as if they were not
 * translated yet, and UnwritableMessagesException carries it. A failure no translation has alone (the source,
 * or the file as a whole) is thrown as it was.
 *
 * @internal
 */
final readonly class FileWriter
{
    /**
     * The tree with the message at $path alone.
     *
     * @param non-empty-list<string> $path
     */
    private static function only(FilePathContainer $tree, array $path): FilePathContainer
    {
        $rest = array_slice($path, 1);
        $children = array_intersect_key($tree->children, [$path[0] => true]);

        if ($rest !== []) {
            $children = array_map(static fn (FilePathContainer|Message $child): FilePathContainer|Message => $child instanceof FilePathContainer ? self::only($child, $rest) : $child, $children);
        }

        return new FilePathContainer($children);
    }

    /**
     * @param Closure(TranslationFile): string $write format(), formatOver() or formatOverTemplate() of the formatter
     * @param list<UnwrittenMessage> $untranslated messages left out of $file already: no provider translated them
     *
     * @throws TranslatorExceptionInterface
     */
    public function write(FormatterInterface $formatter, TranslationFile $file, Closure $write, array $untranslated = []): string
    {
        try {
            $content = $write($file);
        } catch (TranslatorExceptionInterface $exception) {
            $unwritten = [];
            $trees = $file->trees;

            foreach ($file->translations() as $locale => $tree) {
                $trees[$locale] = $this->writable($formatter, $file, $locale, $tree, [], $unwritten);
            }

            if ($unwritten === []) {
                throw $exception;
            }

            throw new UnwritableMessagesException($write(new TranslationFile($file->sourceLocale, $trees)), [...$untranslated, ...$unwritten]);
        }

        if ($untranslated !== []) {
            throw new UnwritableMessagesException($content, $untranslated);
        }

        return $content;
    }

    /**
     * The tree without the messages the formatter cannot write alone.
     *
     * @param list<string> $path
     * @param list<UnwrittenMessage> $unwritten
     */
    private function writable(FormatterInterface $formatter, TranslationFile $file, string $locale, FilePathContainer $tree, array $path, array &$unwritten): FilePathContainer
    {
        $children = [];

        foreach ($tree->children as $key => $child) {
            $key = (string) $key;

            if ($child instanceof FilePathContainer) {
                $children[$key] = $this->writable($formatter, $file, $locale, $child, [...$path, $key], $unwritten);

                continue;
            }

            $reason = $this->failure($formatter, $file, $locale, [...$path, $key]);

            if ($reason === null) {
                $children[$key] = $child;
            } else {
                $unwritten[] = new UnwrittenMessage([...$path, $key], $locale, $reason);
            }
        }

        return new FilePathContainer($children);
    }

    /**
     * Why the formatter cannot write the message alone, in a file of its language (and of the source, when the
     * format holds it too).
     *
     * @param non-empty-list<string> $path
     */
    private function failure(FormatterInterface $formatter, TranslationFile $file, string $locale, array $path): TranslatorExceptionInterface|null
    {
        $trees = [];

        foreach ($file->trees as $treeLocale => $tree) {
            if ($treeLocale === $locale || $treeLocale === $file->sourceLocale) {
                $trees[$treeLocale] = self::only($tree, $path);
            }
        }

        try {
            $formatter->format(new TranslationFile($file->sourceLocale, $trees));

            return null;
        } catch (TranslatorExceptionInterface $exception) {
            return $exception;
        }
    }
}
