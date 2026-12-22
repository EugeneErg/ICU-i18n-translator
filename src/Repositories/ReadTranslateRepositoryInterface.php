<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

interface ReadTranslateRepositoryInterface
{
    /**
     * A stored text in any language: tells the language of a text that is known.
     */
    public function findByPattern(string $pattern): Translate|null;

    /**
     * The stored texts of a language among the given, exactly as given (case and spaces included).
     *
     * @param list<string> $patterns any number of them: split a query too long for the storage
     *
     * @return list<Translate> in any order
     */
    public function findMany(array $patterns, string $locale): array;

    /**
     * Everything linked to the groups in the languages.
     *
     * @param list<GroupId> $groupIds any number of them: split a query too long for the storage
     * @param list<string> $locales
     *
     * @return list<GroupTranslate> in any order
     */
    public function links(array $groupIds, array $locales): array;

    /**
     * The links of every group to the translates.
     *
     * @param list<TranslateId> $translateIds any number of them: split a query too long for the storage
     *
     * @return list<GroupTranslate> in any order
     */
    public function linksTo(array $translateIds): array;
}
