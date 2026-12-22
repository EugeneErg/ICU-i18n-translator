<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

interface WriteGroupRepositoryInterface
{
    /**
     * @param list<NewGroup> $groups
     *
     * @return list<Group> in the same order
     */
    public function createMany(array $groups): array;

    /**
     * Not called by the library: groups are shared by every file and message with the
     * same text and keep its translations, so they are never deleted automatically.
     */
    public function delete(GroupId $id): void;
}
