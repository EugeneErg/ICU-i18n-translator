<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

interface WriteTranslateRepositoryInterface
{
    /**
     * A text of a language is stored once: one that is there already stays as it is and is returned.
     *
     * @param list<string> $patterns each once
     *
     * @return list<Translate> in the same order
     */
    public function createMany(array $patterns, string $locale): array;

    /**
     * Deletes the translate together with its links: group links that point to it are
     * removed and links that use it as their source keep no source (a cascade and a
     * "set null" foreign key do exactly that).
     */
    public function delete(TranslateId $translateId): void;
}
