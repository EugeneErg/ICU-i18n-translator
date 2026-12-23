<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;

interface WriteGroupTranslateRepositoryInterface
{
    /**
     * The library deletes the links that a slot has, and creates its new one, in one transaction (see
     * TransactionInterface): a slot has one text.
     *
     * @param list<GroupTranslate> $links
     */
    public function createMany(array $links): void;

    /**
     * @param list<GroupTranslate> $links as they were read: a link is its group, key and translate
     */
    public function deleteMany(array $links): void;
}
