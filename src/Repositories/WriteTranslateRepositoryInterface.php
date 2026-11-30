<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

interface WriteTranslateRepositoryInterface
{
    public function create(string $pattern, string $locale): Translate;

    /**
     * Deletes the translate together with its links: group links that point to it are
     * removed and links that use it as their source keep no source (a cascade and a
     * "set null" foreign key do exactly that).
     */
    public function delete(TranslateId $translateId): void;
}
