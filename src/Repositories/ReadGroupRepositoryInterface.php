<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

interface ReadGroupRepositoryInterface
{
    /**
     * @param list<GroupId> $ids any number of them: split a query too long for the storage
     *
     * @return list<Group> those that exist, in any order
     */
    public function findMany(array $ids): array;

    /**
     * The messages with one of the texts, exactly as given (case and spaces included), in every context.
     *
     * @param list<string> $originalPatterns
     * @param string|null $locale null: in any language
     *
     * @return list<Group> in any order
     */
    public function findByPatterns(array $originalPatterns, string|null $locale = null): array;

    /**
     * @return list<Group> in the order they were created
     */
    public function list(int $offset, int $limit): array;
}
