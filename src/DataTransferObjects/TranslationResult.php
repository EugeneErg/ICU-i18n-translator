<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\DataTransferObjects;

use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Exception;

/**
 * What a provider made of the texts of a request, by their numbers in it. A text that is in neither list failed too.
 */
final readonly class TranslationResult
{
    /**
     * @param array<int, Translated> $translated
     * @param array<int, Exception> $failures why a text was not translated: only these go to the next provider
     */
    public function __construct(
        public array $translated,
        public array $failures = [],
    ) {
    }
}
