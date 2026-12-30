# Exceptions

[← Readme](../README.md)

All exceptions implement `TranslatorExceptionInterface`:

| Exception | When |
|---|---|
| `FormatNotFoundException` | Unknown file format key passed to `addFile()`/`getFile()` |
| `FormatCannotMergeException` | `updateFile()` for a format that only writes files from scratch, `updateFileFromTemplate()` for one without templates |
| `FileNotFoundException` | File not found in DB when calling `getFile()` |
| `GroupNotFoundException` | Group not found when calling `getTranslates()` or `setTranslate()` |
| `UnknownTranslateKeyException` | `setTranslate()` called with a key that is neither a variant nor a plural form slot of the language |
| `IncorrectTransferPatternException` | Invalid ICU pattern or argument values, or `setTranslate()` called with a multi-variant pattern |
| `UnexpectedTranslateDirectionException` | No registered translator supports the requested locale pair |
| `TranslationFailedException` | Every translator supporting the locale pair failed (last error in `getPrevious()`) |
| `LostPlaceholderException` | A translator dropped or invented an argument placeholder (reported as the cause of `TranslationFailedException`) |
| `MalformedMarkupException` | A translator repeated a tag or broke the nesting of the markup (the cause of `TranslationFailedException`); a subclass of `IncorrectTransferPatternException` |
| `InvalidLocaleException` | An empty or malformed locale |
| `InvalidPaginationException` | `getGroups()`/`getFiles()` called with a page or page size below 1 |
| `UnwritableMessagesException` | `getFile()`/`updateFile()`/`updateFileFromTemplate()`: some translations are left out — the format cannot write them, or no provider made them; `$content` is the file without them, `$messages` what was left out and why |
| `UnsupportedLanguagesException` | `getFile()` asked for more languages than the format holds, or for none |
| `SourceLanguageMissingException` | `addFile()` of a file without its source language (a translation: use `importTranslations()`) |

```php
use EugeneErg\IcuI18nTranslator\Exceptions\TranslatorExceptionInterface;

try {
    $result = $translator->translateText('Hello', toLocale: 'klingon', fromLocale: 'en');
} catch (TranslatorExceptionInterface $e) {
    // handle
}
```
