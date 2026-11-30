<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Services;

use EugeneErg\IcuI18nTranslator\Exceptions\InvalidLocaleException;
use Locale;

/**
 * One spelling per locale: "EN" → "en", "en-us" / "en_US" → "en_US", "zh-hant-tw" → "zh_Hant_TW"
 * (the ICU form used by php-intl). Without it the same language stored under
 * different spellings is treated as different languages.
 *
 * @internal
 */
final readonly class LocaleNormalizer
{
    /**
     * @throws InvalidLocaleException
     */
    public function normalize(string $locale): string
    {
        $trimmed = trim($locale);

        if ($trimmed === '' || preg_match('/\\A[A-Za-z]{2,8}(?:[-_][A-Za-z0-9]{1,8})*\\z/', $trimmed) !== 1) {
            throw new InvalidLocaleException($locale);
        }

        return Locale::canonicalize($trimmed) ?? throw new InvalidLocaleException($locale);
    }

    /**
     * @throws InvalidLocaleException
     */
    public function normalizeNullable(string|null $locale): string|null
    {
        return $locale === null ? null : $this->normalize($locale);
    }
}
