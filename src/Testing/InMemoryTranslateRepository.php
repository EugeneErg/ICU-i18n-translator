<?php

declare(strict_types=1);

namespace EugeneErg\IcuI18nTranslator\Testing;

use EugeneErg\IcuI18nTranslator\Entities\GroupTranslate;
use EugeneErg\IcuI18nTranslator\Entities\Translate;
use EugeneErg\IcuI18nTranslator\Repositories\ReadTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\Repositories\WriteTranslateRepositoryInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\IcuI18nTranslator\ValueObjects\TranslateId;

use function in_array;

final readonly class InMemoryTranslateRepository implements ReadTranslateRepositoryInterface, WriteTranslateRepositoryInterface
{
    public function __construct(private InMemoryStore $store)
    {
    }

    public function findByPattern(string $pattern): Translate|null
    {
        foreach ($this->store->translates as $translate) {
            if ($translate->pattern === $pattern) {
                return $translate;
            }
        }

        return null;
    }

    public function findMany(array $patterns, string $locale): array
    {
        return array_values(array_filter(
            $this->store->translates,
            static fn (Translate $translate): bool => $translate->locale === $locale && in_array($translate->pattern, $patterns, true),
        ));
    }

    public function links(array $groupIds, array $locales): array
    {
        $ids = array_map(static fn (GroupId $id): string => $id->value, $groupIds);

        return array_values(array_filter(
            $this->store->groupTranslates,
            static fn (GroupTranslate $link): bool => in_array($link->groupId->value, $ids, true) && in_array($link->translate->locale, $locales, true),
        ));
    }

    public function linksTo(array $translateIds): array
    {
        $ids = array_map(static fn (TranslateId $id): string => $id->value, $translateIds);

        return array_values(array_filter(
            $this->store->groupTranslates,
            static fn (GroupTranslate $link): bool => in_array($link->translate->id->value, $ids, true),
        ));
    }

    public function createMany(array $patterns, string $locale): array
    {
        return array_map(function (string $pattern) use ($locale): Translate {
            $stored = $this->findMany([$pattern], $locale);

            if ($stored !== []) {
                return $stored[0];
            }

            $translate = new Translate(new TranslateId($this->store->nextId()), $pattern, $locale);

            return $this->store->translates[$translate->id->value] = $translate;
        }, $patterns);
    }

    public function delete(TranslateId $translateId): void
    {
        unset($this->store->translates[$translateId->value]);
        // contract: links to a deleted translate disappear, links using it as a source keep no source
        $links = [];

        foreach ($this->store->groupTranslates as $link) {
            if ($link->translate->id->value !== $translateId->value) {
                $links[] = $link->sourceId?->value === $translateId->value
                    ? new GroupTranslate($link->groupId, $link->key, $link->translate)
                    : $link;
            }
        }

        $this->store->groupTranslates = $links;
    }
}
