<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

final readonly class InMemoryTranslateRepository implements ReadTranslateRepositoryInterface, WriteTranslateRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function find(string $pattern, string|null $locale = null): Translate|null
    {
        foreach ($this->store->translates as $translate) {
            if ($translate->pattern === $pattern && ($locale === null || $translate->locale === $locale)) {
                return $translate;
            }
        }

        return null;
    }

    public function findByGroup(GroupId $groupId, string $key, string $locale): Translate|null
    {
        return $this->groupListByKey($groupId, $locale)[$key] ?? null;
    }

    public function groupListByKey(GroupId $groupId, string $locale): array
    {
        $result = [];

        foreach ($this->store->groupTranslates as $link) {
            $translate = $this->store->translates[$link->translateId->value] ?? null;

            if ($link->groupId->value === $groupId->value && $translate !== null && $translate->locale === $locale) {
                $result[$link->key] = $translate;
            }
        }

        return $result;
    }

    public function groupLinksByKey(GroupId $groupId, string $locale): array
    {
        $result = [];

        foreach ($this->store->groupTranslates as $link) {
            $translate = $this->store->translates[$link->translateId->value] ?? null;

            if ($link->groupId->value === $groupId->value && $translate !== null && $translate->locale === $locale) {
                $result[$link->key] = $link;
            }
        }

        return $result;
    }

    public function keysListByKey(GroupId $groupId, string $locale, array $keys): array
    {
        return array_intersect_key($this->groupListByKey($groupId, $locale), array_flip($keys));
    }

    public function create(string $pattern, string $locale): Translate
    {
        $translate = new Translate(new TranslateId($this->store->nextId()), $pattern, $locale);

        return $this->store->translates[$translate->id->value] = $translate;
    }

    public function delete(TranslateId $translateId): void
    {
        unset($this->store->translates[$translateId->value]);
        // contract: links to a deleted translate disappear, links using it as a source keep no source
        $links = [];

        foreach ($this->store->groupTranslates as $link) {
            if ($link->translateId->value !== $translateId->value) {
                $links[] = $link->sourceId?->value === $translateId->value
                    ? new GroupTranslate($link->groupId, $link->translateId, $link->key, null)
                    : $link;
            }
        }

        $this->store->groupTranslates = $links;
    }
}
