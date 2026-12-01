<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use InvalidArgumentException;

/**
 * The content of one file in one or more languages: a JSON file holds one, an XLIFF or
 * PO file holds the source and a translation, a String Catalog holds all of them.
 */
final readonly class TranslationFile
{
    /**
     * @param string $sourceLocale the language the messages were written in
     * @param array<string, FilePathContainer> $trees locale => messages
     */
    public function __construct(
        public string $sourceLocale,
        public array $trees,
    ) {
        if ($trees === []) {
            throw new InvalidArgumentException('A file has at least one language.');
        }
    }

    /**
     * A file in one language.
     */
    public static function single(string $locale, FilePathContainer $tree): self
    {
        return new self($locale, [$locale => $tree]);
    }

    /**
     * The only tree of a file in one language (FileLanguages::One).
     */
    public function first(): FilePathContainer
    {
        foreach ($this->trees as $tree) {
            return $tree;
        }

        throw new InvalidArgumentException('A file has at least one language.'); // @codeCoverageIgnore
    }

    /**
     * The language of first(): the language a file of one language is written in.
     */
    public function firstLocale(): string
    {
        return (string) array_key_first($this->trees);
    }

    public function source(): FilePathContainer|null
    {
        return $this->trees[$this->sourceLocale] ?? null;
    }

    /**
     * @return array<string, FilePathContainer> locale => messages, without the source
     */
    public function translations(): array
    {
        return array_diff_key($this->trees, [$this->sourceLocale => true]);
    }

    /**
     * The languages after the source, in their order.
     *
     * @return list<string>
     */
    public function targetLocales(): array
    {
        return array_map('strval', array_keys($this->translations()));
    }
}
