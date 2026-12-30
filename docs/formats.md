# File formats

[← Readme](../README.md)

A format is a `FormatterInterface`: it turns a file into trees of messages, one per language the file holds, and
back. Ready ones are packages:

| Package | Files |
|---|---|
| `eugene-erg/json-formatter-icu-i18n-translator` | JSON: FormatJS, i18next, vue-i18n, Laravel `lang/*.json` |
| `eugene-erg/php-array-formatter-icu-i18n-translator` | Laravel `lang/*/*.php`, parsed, never executed |
| `eugene-erg/yaml-formatter-icu-i18n-translator` | Symfony `translations/*.yaml` |
| `eugene-erg/android-resources-formatter-icu-i18n-translator` | Android `strings.xml` |
| `eugene-erg/xliff-formatter-icu-i18n-translator` | XLIFF 1.2 and 2.0: Symfony, Crowdin, Lokalise, Phrase |
| `eugene-erg/xcstrings-formatter-icu-i18n-translator` | Apple String Catalogs (`.xcstrings`) |
| `eugene-erg/po-formatter-icu-i18n-translator` | gettext `.po` and `.pot` |
| `eugene-erg/mo-formatter-icu-i18n-translator` | gettext `.mo`, written only |
| `eugene-erg/l10n-php-formatter-icu-i18n-translator` | WordPress `.l10n.php`, written only |
| `eugene-erg/markdown-formatter-icu-i18n-translator` | Markdown pages |

## Writing one

```php
use EugeneErg\IcuI18nTranslator\DataTransferObjects\FilePathContainer;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Message;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationFile;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\FormatterInterface;
use EugeneErg\IcuI18nTranslator\Syntax\IcuSyntax;
use EugeneErg\IcuI18nTranslator\Syntax\MessageSyntaxInterface;

final readonly class JsonFormatter implements FormatterInterface
{
    public function __construct(private MessageSyntaxInterface $syntax = new IcuSyntax())
    {
    }

    public function languages(): FileLanguages
    {
        return FileLanguages::One;            // SourceAndTarget for XLIFF/PO, All for a String Catalog
    }

    public function parse(string $content, string $locale): TranslationFile
    {
        $tree = $this->tree(json_decode($content, true, flags: JSON_THROW_ON_ERROR), $locale);

        return TranslationFile::single($locale, $tree);
    }

    public function format(TranslationFile $file): string
    {
        return json_encode($this->data($file->first(), $file->firstLocale()), JSON_THROW_ON_ERROR);
    }

    private function tree(array $data, string $locale): FilePathContainer
    {
        $children = [];
        foreach ($data as $key => $value) {
            $children[$key] = is_array($value) ? $this->tree($value, $locale) : new Message($this->syntax->toIcu($value, $locale));
        }
        return new FilePathContainer($children);
    }

    private function data(FilePathContainer $tree, string $locale): array
    {
        return array_map(
            fn ($child) => $child instanceof FilePathContainer ? $this->data($child, $locale) : $this->syntax->fromIcu($child->types, $locale),
            $tree->children,
        );
    }
}
```

- **Messages in the tree are `Message`**: the parsed ICU (`Types`) and, when the file has them, a `context` that
  tells apart the same text (gettext `msgctxt`) and a `note` for a translator (`#.`, `<note>`, a catalog comment).
  The context becomes part of what the translation is stored under (`"<file context> / <message context>"`); the
  note is kept with the key, given to providers of whole messages and returned on export, so a format can write it.
  On export `machine` says whether a provider made the translation (a form of it included): a format that has a
  mark for it (PO `fuzzy`, an XLIFF or String Catalog state) writes it. On import that mark decides over the
  `ImportMode`: `true` keeps the text a machine's, `false` makes it a person's — an editor that cleared the mark
  approved it. `null`, the default, leaves it to the mode.
- **Messages are always ICU.** How a file writes them is its `MessageSyntaxInterface`:
  `IcuSyntax` takes ICU as it is, `TextSyntax` is plain text in which `{` is a character, and packages add others
  (Laravel `:name` and `a|b`, printf `%1$s`).
- **A file names its languages** in the returned `TranslationFile`: the source language and a tree for each
  language. Formats such as XLIFF read them from the file; `$locale` is what the caller passed.
- **A format whose files hold more than texts** (comments, states, other languages) implements
  `MergingFormatterInterface::formatOver(TranslationFile $file, string $base)`: it writes the texts into the file as
  it is now and keeps the rest. `updateFile()` uses it.
- **A format whose files are made from a template of their own** (a gettext `.pot`) implements
  `TemplateMergingFormatterInterface::formatOverTemplate(TranslationFile $file, string $base, string $template)`:
  `$base` brought up to date with the template, as msgmerge does. `updateFileFromTemplate()` uses it.
- **A format whose texts are XML** (XLIFF, Android resources) implements `MarkupFormatterInterface::markup()`:
  inline elements and entities stay in the message (`Click <g id="1">here</g> &amp; go`), and the translator keeps
  them intact. Providers of texts see only the words — every tag is a placeholder they must give back once, in an
  order in which the elements still nest (`Click {0}here{1} & go`); a provider that breaks them is skipped like one
  that loses an ICU argument. A whole-message answer or an imported translation is stored only with the same tags
  and codes, well formed; otherwise the message is skipped with the reason. Elements named in `Markup::$codes`
  are codes with their content (XLIFF `<ph>`, Android `<xliff:g>`). CDATA is words: its tags are text, and a
  translation gives it back escaped (`&lt;b&gt;`). A message of such a file must be well-formed
  XML itself, and is given back so: when the shortest form would share a start tag between plural variants, every
  variant stands whole. Messages from code (`translateMessage()`) and `setTranslate()` are not checked.
- **`Testing\InMemoryTranslator`** runs the whole import and export path in memory. Use it to test a format
  against the real translator, not only on its own.
