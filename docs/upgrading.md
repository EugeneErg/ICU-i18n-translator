# Upgrading

[← Readme](../README.md)

## Upgrading to 5.x

5.0 reads and writes the storage in lists, and has one way to ask a provider. Nothing changes for those who use
`Translator` with ready packages: update them together. The tables stay as they are.

**Providers.** `TranslatorInterface` is `canTranslate()` and `translate(TranslationRequest $request): TranslationResult`
(see [Providers](providers.md#writing-one)):

- `BatchTranslatorInterface` is gone: every request is a list of texts. `translateWithDetect()` is a request with
  `fromLocale` null.
- `PartialBatchException` is gone: return the failures in `TranslationResult`.
- A text comes with its own context, note and keys. A request may have texts of several contexts.
- `new Translated($pattern, $locale)`: the arguments changed places, and the language is optional.

**Repositories.**

| Was | Is |
|---|---|
| `ReadGroup::find()`, `findByPattern()` | `findMany()`, `findByKeys(list<GroupKey>)` |
| `WriteGroup::create()` | `createMany(list<NewGroup>)` |
| `ReadPath::findById()`, `findChild()`, `listByParentId()` | `find()`, `listByParentIds()` |
| `WritePath::create()`, `delete()` | `createMany(list<NewPath>)`, `deleteMany()` |
| `ReadTranslate::find()` | `findByPattern()` (any language), `findMany()` |
| `ReadTranslate::findByGroup()`, `groupListByKey()`, `keysListByKey()`, `groupLinksByKey()` | `links()`, `linksTo()` |
| `WriteTranslate::create()` | `createMany()` |
| `WriteGroupTranslate::create()`, `deleteByGroupId()` | `createMany()`, `deleteMany()` |

`Entities\GroupTranslate` holds the `Translate` itself instead of its id.

**Behaviour.** The stored order of a file always follows the file. A text no provider translated is asked once in a call
instead of twice.

## Upgrading to 4.x

4.0 lets a file say more about its messages than their text.

- Leaves of `FilePathContainer` are `DataTransferObjects\Message` (`types`, `context`, `note`) instead of `Types`:
  formats wrap what they parse in `new Message($types)` and read `$message->types` on export.
- `Path` has `note`, and `WritePathRepositoryInterface::create()` takes `?string $note`: add a nullable text column
  `note` to the table of paths.
- A message whose file gives a context is stored under `"<file context> / <message context>"`. PO entries with
  `msgctxt` shared one translation per text before; after the upgrade they are translated apart, once.
- `SourceMessage` has `note`: providers of whole messages get what the files explain (several notes of one message
  joined by new lines).

## Upgrading to 3.x

3.0 changes how file formats work, so that a file can hold several languages (XLIFF, PO, String Catalogs) and a
message syntax (Laravel, printf) is separate from the file structure.

- `FormatterInterface`: `languages(): FileLanguages`, `parse(string $content, string $locale): TranslationFile`,
  `format(TranslationFile $file): string`. A format of one language uses `TranslationFile::single($locale, $tree)`,
  `$file->first()` and `$file->firstLocale()`.
- Messages in `FilePathContainer` are always `Types`. A string leaf was taken as plain text, which made formats that
  returned ICU strings store `{0}` as text; now the type does not allow it. Parse messages with a
  `MessageSyntaxInterface` (`IcuSyntax` for ICU, `TextSyntax` for plain text).
- `addFile(..., asTranslation: true)` is `importTranslations($format, $name, $content, $locale)`.
- `getFile($format, $name, ...$locales)`: one locale as before; formats of all languages take several.
- The in-memory repositories used by the tests are public in `EugeneErg\IcuI18nTranslator\Testing`, with
  `InMemoryTranslator` that wires them.
- Requires `eugene-erg/icu-message-format-parser` ^2.0.2 (apostrophes as in ICU: `Don't` is plain text).
