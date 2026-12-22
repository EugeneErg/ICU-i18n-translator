<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;

use function in_array;

final readonly class InMemoryGroupTranslateRepository implements WriteGroupTranslateRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    private static function id(GroupTranslate $link): string
    {
        return $link->groupId->value . "\0" . $link->translate->id->value . "\0" . $link->key;
    }

    public function createMany(array $links): void
    {
        $this->store->groupTranslates = [...$this->store->groupTranslates, ...$links];
    }

    public function deleteMany(array $links): void
    {
        $ids = array_map(self::id(...), $links);
        $this->store->groupTranslates = array_values(array_filter(
            $this->store->groupTranslates,
            static fn (GroupTranslate $link): bool => !in_array(self::id($link), $ids, true),
        ));
    }
}
