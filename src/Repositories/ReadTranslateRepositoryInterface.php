<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Repositories;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;

interface ReadTranslateRepositoryInterface
{
    public function find(string $pattern, string|null $locale = null): Translate|null;

    public function findByGroup(GroupId $groupId, string $key, string $locale): Translate|null;

    /**
     * @return array<string, Translate>
     */
    public function groupListByKey(GroupId $groupId, string $locale): array;

    /**
     * Links of the group to translates in $locale, keyed by their key. A link with a
     * source is a machine translation; without one it was written by a person
     * (or it is the message itself, in the language of the group).
     *
     * @return array<string, GroupTranslate>
     */
    public function groupLinksByKey(GroupId $groupId, string $locale): array;

    /**
     * @param string[] $keys
     *
     * @return array<string, Translate>
     */
    public function keysListByKey(GroupId $groupId, string $locale, array $keys): array;
}
