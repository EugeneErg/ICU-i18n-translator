# Storage

[← Readme](../README.md)

## Core concept

The translation memory is four tables, behind repository interfaces: the DBAL package and the Laravel package
implement them; implement them yourself only for another storage.

```
translate          — one translated variant
  pattern          "5 éléments"
  locale           "fr"

group              — one ICU message
  original_pattern "{count, plural, one {# item} other {# items}}"
  pattern          "{count, plural, one {0} other {1}}"   ← selector pattern
  locale           "en"
  context          optional hint for the translator ("e-commerce product list")

group_translates   — which translate belongs to which group variant
  group_id, translate_id, key, source_id

path               — node in a localization file tree
  parent_id, group_id, value, note   ← note: what the file explains about the message
```

A `group` never stores translated text directly. It stores the ICU selector and points to `translate` records through `group_translates`. This means the string `{count} item` can be reused across many groups.

## The repositories and the transaction

Take them from [dbal-icu-i18n-translator](https://github.com/EugeneErg/dbal-icu-i18n-translator) (`DbalStorage`:
`schema()->install()` creates the tables, `translator()` builds the `Translator`), or from the Laravel package. Implementing them over another
storage looks like this:

```php
// All interfaces are in EugeneErg\IcuI18nTranslator\Repositories\
// Read and Write are separated — you can use different sources for each.

class DoctrineGroupRepository implements
    ReadGroupRepositoryInterface,
    WriteGroupRepositoryInterface
{
    public function findByKeys(array $keys, ?string $locale = null): array
    {
        // $keys are pairs of a text and its context: a hash of both makes them one indexed column
        // SELECT ... WHERE hash IN (?, ?, …) AND (locale = ? OR ? IS NULL) ORDER BY id
    }

    public function createMany(array $groups): array
    {
        // INSERT INTO groups ... for every NewGroup; returns a Group for each, in the same order
    }

    // ... findMany(), list(), delete()
}
```

Everything is read and written in lists: `getFile()` of a file makes the same few calls (five when nothing is
missing) for ten messages and for ten thousand. A list may be longer than a query of your database allows
(`IN (…)`, bound parameters): split it inside the repository.

`TransactionInterface` is a transaction of the same database. It locks the messages or the file that change:

```php
final readonly class MyTransaction implements TransactionInterface
{
    public function run(array $locked, Closure $work): mixed
    {
        // BEGIN; SELECT id FROM groups WHERE id IN (…) ORDER BY id FOR UPDATE, the same for the paths of $locked;
        // return $work(); COMMIT — or ROLLBACK when it throws. After a deadlock $work may be run again.
    }
}
```

The translator asks providers outside of it, so it takes milliseconds. Without one (the parameter is optional) a process
that stops between two writes can lose what it was replacing, and a text of a person saved in the same moment as one of a
machine can be lost.

The trait `Testing\StoragePromises` checks a storage of yours with PHPUnit: what is stored once, what goes with what is
deleted, a process that stops in the middle, two that write at once.

## What a storage has to keep

Read and Write repositories are separate interfaces. This lets you point reads at a read replica and writes at a primary, or use a cache layer for reads only. Inside a transaction the reads have to come from the primary too (Doctrine and Laravel do that by themselves).

Repository contracts worth knowing:

- `WriteTranslateRepositoryInterface::delete()` also removes the group links of the translate and clears it as a source (a cascade / "set null" foreign key does this).
- `ReadTranslateRepositoryInterface::links()` returns the links of groups with their translates; a link with `source_id` is a machine translation.
- `ReadPathRepositoryInterface::listByParentIds()` keeps the order of creation: it is the order of the file.
- Texts are compared exactly, case and spaces included: mind the collation of your database.
- What is there already is not created again and stays as it is: a message, a text, a key of a file.
- `WriteGroupRepositoryInterface::delete()` is never called by the library: groups are shared translation memory.
