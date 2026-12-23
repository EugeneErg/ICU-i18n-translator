<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\NewGroup;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

interface WriteGroupRepositoryInterface
{
    /**
     * A message (its text, context and language) is stored once: one that is there already, another process has
     * created it meanwhile say, stays as it is and is returned.
     *
     * @param list<NewGroup> $groups
     *
     * @return list<Group> in the same order
     */
    public function createMany(array $groups): array;

    /**
     * Not called by the library: groups are shared by every file and message with the
     * same text and keep its translations, so they are never deleted automatically.
     *
     * The links of the group go with it, and the keys of files that name it stay without a message (a cascade and a
     * "set null" foreign key).
     */
    public function delete(GroupId $id): void;
}
