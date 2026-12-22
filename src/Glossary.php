<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator;

use EugeneErg\IcuI18nTranslator\Exceptions\InvalidLocaleException;
use EugeneErg\IcuI18nTranslator\Services\LocaleNormalizer;
use InvalidArgumentException;

use const PREG_SPLIT_DELIM_CAPTURE;

/**
 * The words of a project: names no translation changes, and terms with a translation of their own.
 *
 *     new Glossary(
 *         keep: ['Acme Pay', 'GitHub'],
 *         terms: ['checkout' => ['ru' => 'оформление заказа', 'de' => 'Kasse']],
 *     );
 *
 * A name is kept by the translator itself, whatever the provider: it stands in the text as a placeholder. A term is
 * told to the provider with the texts that have it: only a provider can put it into the case and the number the
 * sentence needs, so it is a request and not a guarantee.
 *
 * Names are found as they are written, terms in any case; both as whole words.
 */
final readonly class Glossary
{
    /**
     * A letter or digit that a word goes on with. In the writings without spaces between words, and in Korean, where
     * particles are written together with a word, a neighbour says nothing: "使用GitHub登录", "GitHub에서".
     */
    private const LETTER = '(?![\\p{Han}\\p{Hiragana}\\p{Katakana}\\p{Hangul}\\p{Thai}\\p{Lao}\\p{Khmer}\\p{Myanmar}])[\\p{L}\\p{M}\\p{N}_]';

    /**
     * @var list<string> the longest first: "Acme Pay" before "Acme"
     */
    private array $names;

    /**
     * @var array<array-key, array<string, string>> term => language => translation
     */
    private array $translations;

    /**
     * @param list<string> $keep names that stay as they are in every language
     * @param array<array-key, array<string, string>> $terms translations of a term by language; "pt" is for "pt_BR" too,
     *                                                       when that has none of its own
     *
     * @throws InvalidLocaleException
     */
    public function __construct(array $keep = [], array $terms = [])
    {
        $locales = new LocaleNormalizer();
        $translations = [];

        foreach ([...$keep, ...array_map('strval', array_keys($terms))] as $word) {
            if (trim($word) === '') {
                throw new InvalidArgumentException('A word of a glossary cannot be empty.');
            }
        }

        foreach ($terms as $term => $byLocale) {
            foreach ($byLocale as $locale => $translation) {
                if (trim($translation) === '') {
                    throw new InvalidArgumentException("The translation of \"{$term}\" into {$locale} is empty.");
                }

                $translations[$term][$locales->normalize($locale)] = $translation;
            }
        }

        usort($keep, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
        $this->names = array_values(array_unique($keep));
        $this->translations = $translations;
    }

    /**
     * Whether the text has the word, in any case.
     */
    public static function mentions(string $text, string $word): bool
    {
        return preg_match('/' . self::whole($word) . '/iu', $text) === 1;
    }

    private static function whole(string $word): string
    {
        return '(?<!' . self::LETTER . ')' . preg_quote($word, '/') . '(?!' . self::LETTER . ')';
    }

    /**
     * @param array<string, string> $byLocale
     */
    private static function inLocale(array $byLocale, string $locale): string|null
    {
        do {
            if (isset($byLocale[$locale])) {
                return $byLocale[$locale];
            }

            $end = strrpos($locale, '_');
            $locale = $end === false ? '' : substr($locale, 0, $end);
        } while ($locale !== '');

        return null;
    }

    /**
     * The text cut at its names: every second part, from the second, is a name.
     *
     * @return non-empty-list<string>
     */
    public function split(string $text): array
    {
        if ($this->names === []) {
            return [$text];
        }

        $parts = preg_split('/(' . implode('|', array_map(self::whole(...), $this->names)) . ')/u', $text, flags: PREG_SPLIT_DELIM_CAPTURE);

        return $parts === false || $parts === [] ? [$text] : $parts; // not UTF-8: no names in it
    }

    /**
     * The names of the text, each once.
     *
     * @return list<string>
     */
    public function namesIn(string $text): array
    {
        $names = [];

        foreach ($this->split($text) as $index => $part) {
            if ($index % 2 === 1) {
                $names[] = $part;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * The terms of the text that have a translation into the language.
     *
     * @return array<array-key, string> term => translation
     */
    public function termsIn(string $text, string $locale): array
    {
        $result = [];

        foreach ($this->translations as $term => $byLocale) {
            $translation = self::inLocale($byLocale, $locale);

            if ($translation !== null && self::mentions($text, (string) $term)) {
                $result[$term] = $translation;
            }
        }

        return $result;
    }
}
