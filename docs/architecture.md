# Architecture

[← Readme](../README.md)

```
Translator                          facade, public API
├── Services\MessageService         translateText() / translateMessage()
├── Files\SourceImporter            addFile(): the stored file becomes equal to the source
├── Files\TranslationImporter       importTranslations(): what people wrote elsewhere
├── Files\FileExporter              getFile() / updateFile(): a file in a language, what is missing translated
├── Files\StoredFiles               getFiles() / getMachineKeys() / the trees of files
├── Services\CatalogService         getGroups() / getTranslates() / setTranslate() / delete…()
│
├── Files\FileWriter                a file without the translations its format cannot write
├── Files\FileTree                  files in the storage: read by levels, written where they changed
├── Translation\TranslationMemory   translates what is missing
├── Translation\StoredTranslations  the translations of a call: read at once, changed in memory, written at once
├── Translation\Links               one text of a slot: changed whole, in a transaction
├── Translation\VariantTranslator   variants → providers, ICU arguments and tags as checked placeholders
├── Markup\MarkedText               XML markup of messages: words and tags, the same tags in a translation
├── Translation\ProviderChain       TranslatorInterface[] in order, a failed text goes to the next
├── Translation\MessageChain        MessageTranslatorInterface[]: whole messages, checked, before the variants
├── Glossary                        names no provider changes, terms with a translation of their own
├── Plural\LocaleVariator           plural form slots of the target language (PluralRules, SlotKey)
├── Translation\IcuMessages         parsing/formatting with translator exceptions
├── LocaleNormalizer                one spelling per locale
│
├── FormatterInterface[]            file formats: structure (JSON, YAML, XLIFF…) + MessageSyntaxInterface
│                                   (+ MarkupFormatterInterface for XML texts)
├── TranslatorInterface[]           external API adapters (DeepL, Google, OpenAI, …)
├── MessageTranslatorInterface[]    providers of whole ICU messages (language models)
└── 7 repository interfaces         your storage layer, with TransactionInterface
```

The services are `@internal`: use them through `Translator`.

## Static analysis & tests

```bash
composer check      # pint --test + phpstan (level max, strict rules) + phpunit
composer fix        # apply code style (Laravel Pint, rules in pint.json)
composer coverage   # coverage report (needs pcov or xdebug)
```

The tests run the translator end to end on in-memory repositories (`src/Testing`), which keep the promises of `StoragePromises`
as every storage does. `tests/StorageCallsTest.php` checks
that the number of calls does not grow with the file; `tests/PluralSlotsTest.php` checks the output with php-intl (`EquivalenceChecker` of the parser).
