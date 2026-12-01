<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Repositories\WriteGroupTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

final readonly class InMemoryGroupTranslateRepository implements WriteGroupTranslateRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function create(GroupId $groupId, TranslateId $translateId, string $key, TranslateId|null $sourceId = null): GroupTranslate
    {
        return $this->store->groupTranslates[] = new GroupTranslate($groupId, $translateId, $key, $sourceId);
    }

    public function deleteByGroupId(GroupId $groupId, string|null $key = null, string|null $locale = null): void
    {
        $this->store->groupTranslates = array_values(array_filter(
            $this->store->groupTranslates,
            fn (GroupTranslate $link): bool => !(
                $link->groupId->value === $groupId->value
                && ($key === null || $link->key === $key)
                && ($locale === null || ($this->store->translates[$link->translateId->value] ?? null)?->locale === $locale)
            ),
        ));
    }
}
