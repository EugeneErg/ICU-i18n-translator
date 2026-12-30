# ICU i18n Translator

**Machine translation of your application's language files, for PHP — made once, marked for a person to review,
remembered.** You write the texts in one language; a command writes the files of every other language, keeping
what is already there.

- **The files you already have**: Laravel `lang/`, Symfony `translations/`, gettext PO, XLIFF, JSON, YAML, Android
  resources, Apple String Catalogs, WordPress. Written over themselves: comments, key order, states and what a
  person wrote stay.
- **ICU messages stay valid.** A provider never sees `{count, plural, one {# item} other {# items}}`: every
  variant is translated on its own, arguments and tags are placeholders it must give back, and the target
  language gets its own plural forms (`few`, `many` for Russian).
- **Review, not blind trust.** Machine translations are marked where the format can say it (PO `fuzzy`, XLIFF and
  String Catalog states); a person approves them in Poedit or any editor, and a text a person wrote is never
  translated again.
- **Asked once.** Every translation is stored: a text is sent to a provider once per language, re-runs cost
  nothing.
- **Any provider**, tried in order: DeepL, Google Cloud, Azure, Amazon, LibreTranslate on your own server, Claude
  or any OpenAI-compatible language model, or the free Google endpoint for drafts.

Documentation: **https://eugeneerg.github.io/docs/icu-i18n/** — itself translated by this library.

## In five minutes

On Laravel, with the free Google provider (drafts; put a paid one first for production):

```bash
composer require eugene-erg/laravel-icu-i18n-translate eugene-erg/laravel-google-informal-icu-i18n-translate
php artisan migrate                             # the translation memory
php artisan lang:publish                        # a new app has no lang/ yet: Laravel's own files, in English
php artisan i18n:sync --locale=de --locale=fr   # writes lang/de and lang/fr from lang/{fallback locale}
```

Laravel's own syntax stays as it is: `:name` is never translated, and plurals get the forms of each language —
`'{0} Your cart is empty|{1} :count item|[2,*] :count items'` comes back in Russian with three forms, for 1, 3
and 5. The command says how many texts of each file a provider made: review them before you commit. The free
Google endpoint refuses addresses it takes for a data centre (CI runners, some servers): there, put another provider
first. The languages and the source
can be kept in `config/icu-i18n.php` (`php artisan vendor:publish --tag=icu-i18n-config`).

The same command exists for [Symfony](https://github.com/EugeneErg/symfony-icu-i18n-translator)
(`bin/console icu-i18n:sync`), [CodeIgniter](https://github.com/EugeneErg/codeigniter-icu-i18n-translator),
[Yii](https://github.com/EugeneErg/yii-icu-i18n-translator) and
[WordPress](https://github.com/EugeneErg/wordpress-icu-i18n-translator) (`wp icu-i18n sync`, also the JSON of
script translations); without a framework, [sync](https://github.com/EugeneErg/sync-icu-i18n-translator) keeps any
folder of files in step. Run it in CI and commit what it writes: the files in git are your translations.

## When to use it, and when not

**Use it** when your texts are written in one language and the others can start as machine translations that a
person checks — the usual workflow of software localization (machine translation, then post-editing) — and you want
it in your repository and your CI rather than in a hosted service.

**Do not use it**
- for texts that must not be shown before a professional translated them (legal, medical, contracts) — unless
  nothing ships until a person cleared every mark;
- to translate what your users write, at run time, for other users to read: it can (`translateMessage()`), but
  that is a provider call on a page view and an unreviewed text in front of a user;
- to display messages: formatting is `intl`'s `MessageFormatter` or your framework's translator; this library fills
  the files they read.

## Compared with

| | This library | Crowdin, Lokalise, Phrase | Weblate | A script calling DeepL |
|---|---|---|---|---|
| Where it runs | your repository, your CI | their service | their service or your server | your machine |
| Cost | the provider's (or free) | paid plans | free on your server, or paid hosting | the provider's |
| Machine pre-translation | ✅ any provider, in order | ✅ | ✅ | ✅ one provider |
| What a machine provider gets of an ICU plural | each variant, arguments as placeholders | depends on the service | depends on the setup | the raw message, often broken |
| Translation memory | ✅ in your database | ✅ | ✅ | ❌ |
| Glossary | ✅ names guaranteed with any provider, terms as far as it takes them | ✅ | ✅ | the service's own |
| Your files updated where they are | ✅ comments, order, states kept | through their repository integration | commits to your repository | usually rewritten |
| An editor for translators, roles, discussion | ❌ Poedit or any editor, or one of these | ✅ | ✅ | ❌ |

They are made for teams of translators; this is for a developer who wants the other languages filled, checked and
kept in step without a service. They also combine: this library writes XLIFF and PO that any of them imports.

## Status and support

One maintainer. Releases follow [Semantic Versioning](https://semver.org); what a major version may change, which
versions get fixes, and how to report a vulnerability: [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md),
[security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md). Questions and bugs: the issues of
the package concerned.

Every package is checked in CI on each PHP it supports (8.2 to 8.4; a framework package, the versions of its
framework): PHPStan at its strictest level, Laravel Pint, and tests, with line coverage kept at 100%.

---

# Using the core directly

The rest of this readme is the core package itself — what the framework packages wire for you: its storage
contracts, providers and formats, and every method of `Translator`.

```bash
composer require eugene-erg/icu-i18n-translator
```

## Requirements

- PHP 8.2+
- `ext-intl`
- A storage for the translation memory: [Doctrine DBAL](https://github.com/EugeneErg/dbal-icu-i18n-translator)
  (MySQL, MariaDB, PostgreSQL, SQLite), the Eloquent models of the Laravel package, or the repository interfaces
  implemented over your own database
- One or more providers (`TranslatorInterface`): the packages above, or your own


---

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

---

## Setup

### 1. Storage: the repositories (7 interfaces) and the transaction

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

### 2. Providers: TranslatorInterface

Ready ones are packages: [deepl](https://github.com/EugeneErg/deepl-icu-i18n-translator),
[google-cloud](https://github.com/EugeneErg/google-cloud-icu-i18n-translator),
[azure](https://github.com/EugeneErg/azure-icu-i18n-translator),
[amazon](https://github.com/EugeneErg/amazon-icu-i18n-translator),
[libretranslate](https://github.com/EugeneErg/libretranslate-icu-i18n-translator),
[claude](https://github.com/EugeneErg/claude-icu-i18n-translator),
[llm](https://github.com/EugeneErg/llm-icu-i18n-translator) (any OpenAI-compatible model),
[google-informal](https://github.com/EugeneErg/google-informal-icu-i18n-translator) (free, for drafts). Over HTTP,
[http-provider](https://github.com/EugeneErg/http-provider-icu-i18n-translator) gives what they share. Writing one
— here over DeepL's own client:

```php
use DeepL\DeepLClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;

final readonly class DeepLTranslator implements TranslatorInterface
{
    public function __construct(private DeepLClient $client)
    {
    }

    public function canTranslate(string $toLocale, ?string $fromLocale = null): bool
    {
        $supported = ['en', 'de', 'fr', 'es', 'it', 'nl', 'pl', 'ru', 'ja', 'zh'];

        return in_array($toLocale, $supported, true) && ($fromLocale === null || in_array($fromLocale, $supported, true));
    }

    public function translate(TranslationRequest $request): TranslationResult
    {
        // DeepL takes one context per call: the texts go by context, their numbers are kept
        $byContext = [];
        foreach ($request->texts as $index => $text) {
            $byContext[$text->context ?? ''][$index] = $this->encode($text);
        }

        $translated = [];
        $failures = [];
        foreach ($byContext as $context => $texts) {
            try {
                $results = $this->client->translateText(array_values($texts), $request->fromLocale, $request->toLocale, [
                    'tag_handling' => 'xml',
                    'context' => (string) $context,
                ]);
                foreach (array_keys($texts) as $position => $index) {
                    $translated[$index] = new Translated(
                        $this->decode($results[$position]->text),
                        $results[$position]->detectedSourceLang,   // used when $request->fromLocale is null
                    );
                }
            } catch (\DeepL\DeepLException $exception) {
                $failures += array_fill_keys(array_keys($texts), $exception);   // the other contexts are kept
            }
        }

        return new TranslationResult($translated, $failures);
    }

    private function encode(SourceText $text): string
    {
        // a Variable is a placeholder of an argument ({count}): it must come back as it is
        return implode('', array_map(
            fn (string|Variable $part) => $part instanceof Variable ? "<x id=\"{$part->value}\"/>" : htmlspecialchars($part, ENT_XML1),
            $text->pattern,
        ));
    }

    /** @return list<string|Variable> */
    private function decode(string $text): array
    {
        $pattern = [];
        foreach (preg_split('~<x id="(\d+)"\s*/>~', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $position => $part) {
            if ($position % 2 === 1) {
                $pattern[] = new Variable((int) $part);
            } elseif ($part !== '') {
                $pattern[] = html_entity_decode($part, ENT_XML1);
            }
        }

        return $pattern;
    }
}
```

- `$request->texts` are all the texts to translate at once, each once; the result names them by the same numbers.
- A text it could not translate goes to `failures` with the reason, or is left out: the others are kept, and only
  that one goes to the next provider. Throw only when the whole request failed (the service is down, a wrong key), from
  `canTranslate()` as well when it asks the service: the next provider is tried. When every provider throws, so does `getFile()`.
- `$request->fromLocale` is null when the language is not known (`translateText('Hello', 'de')`): detect it and
  return it in `Translated::$locale`.
- `SourceText` has what is known of the text: `context`, `note` (what the file explains to translators) and `keys`
  (its names in the file), `terms` (those of your [glossary](#glossary) it has). Use what your service has a place for.

### 3. Choose file formats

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

Writing one:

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

### 4. Wire everything together

```php
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\ICUMessageFormatParser\Parser;

$translator = new Translator(
    readGroupRepository:           $readGroupRepo,
    writeGroupRepository:          $writeGroupRepo,
    readTranslateRepository:       $readTranslateRepo,
    writeTranslateRepository:      $writeTranslateRepo,
    writeGroupTranslateRepository: $writeGroupTranslateRepo,
    readPathRepository:            $readPathRepo,
    writePathRepository:           $writePathRepo,
    parser:                        new Parser(),
    translators:                   [new DeepLTranslator($deepLClient)],
    formatters:                    ['json' => new JsonFormatter()],
    transaction:                   $transaction,
);
```

---

## Usage

### Translate plain text

```php
// Source language known
$result = $translator->translateText('Hello world', toLocale: 'fr', fromLocale: 'en');
// → 'Bonjour monde'

// Source language unknown — detected by the API
$result = $translator->translateText('Hello world', toLocale: 'de');
// → 'Hallo Welt'

// With context (improves translation quality for ambiguous terms)
$result = $translator->translateText('File', toLocale: 'fr', fromLocale: 'en', context: 'computer menu item');
// → 'Fichier'  (not 'Dossier' or 'Déposer')
```

### Translate ICU plural

```php
$pattern = '{count, plural, one {# item} other {# items}}';

echo $translator->translateMessage($pattern, ['count' => 1], 'fr', 'en');
// → '1 élément'

echo $translator->translateMessage($pattern, ['count' => 5], 'fr', 'en');
// → '5 éléments'
```

What happens internally:
1. Parser produces selector `{count, plural, one {0} other {1}}` and variants `{count} item`, `{count} items`
2. Each variant is translated independently — the `{count}` variable placeholder is protected from the API
3. Results are cached in DB — the next call for the same pattern+locale costs zero API calls
4. The ICU pattern is reconstructed from translated variants and formatted with `count = 5`
5. Numbers keep the format of the language: `#` is stored as `{count, number}`, so `1000` prints as `1,000` / `1 000`
6. Asking for the language of the message itself (`'en'` here) only registers the message and formats it — no provider is called

### Plural forms of the target language

Languages have different plural categories: English has `one`/`other`, Russian `one`/`few`/`many`/`other`,
Arabic six of them. Every form of the target language gets its own **slot**, and a form the message has not is
machine translated with a number of that form: for Russian `few` the provider gets "2 posts", not "{0} posts",
declines it as Russian declines 2, and the 2 in the answer becomes the plural's number again:

```php
$pattern = '{count, plural, one {# post} other {# posts}}';

$translator->translateMessage($pattern, ['count' => 3], 'ru', 'en'); // '3 поста' — the provider got "2 posts"
$translator->translateMessage($pattern, ['count' => 5], 'ru', 'en'); // '5 постов' — the provider got "5 posts"

$translates = $translator->getTranslates($group->id, 'ru');
// '1@plural:count=few'  => Translate(pattern: '{count, number} поста', machine: true)
// '1@plural:count=many' => Translate(pattern: '{count, number} постов', machine: true)

$translator->getFile('json', 'messages', 'ru');
// {count, plural, one {# пост} few {# поста} other {# постов}}
```

- The number sent is a CLDR sample of the form (php-intl): an integer the text does not hold already, and not 0 or 1,
  which providers often write as words. `#`, `{count}`, `{count, number}` and `#` under an offset are replaced; a
  number with a style (`{count, number, percent}`) is not.
- A translation is taken only if each number comes back exactly as many times as it was sent, as digits
  ("два поста" or "12 постов" for "2 posts" are not). Otherwise, and when the variant does not show the number at
  all (`one {a post}`), the slot stays **empty**: it uses the translation of the variant it would fall into (`other`
  here), as a human would have to write it. `needsReview` marks such slots; `inheritedFrom` says from which key.
- English `one` is the number 1 alone, so it is often written without the number: `one {One post} other {# posts}`.
  Russian `one` is 1, 21, 31…, French 0 and 1: "Один пост" would be shown for 21. When the form has more numbers in the
  target language and `other` shows the number, `one` is translated from it: the provider gets "21 posts", and the file
  has `one {# пост}`. A model's own `one {Этот пост}` is not taken
  for the form either, when there is a provider of texts to ask. For a text of 1 alone in every language write
  `=1 {One post}`: it stays exact. What a person
  wrote stays; `deleteMachineTranslations()` makes providers translate the older texts again.
- A form with the same text as `other` (Russian `many` is "5 постов" here) is not written into the file twice.
- `translateMessage()` translates a form once, the first time a number of it is formatted; `getFile()` translates the
  forms of the whole file in one request with the variants, and asks again for forms that stayed empty.
- A slot can be written by hand: `setTranslate($group->id, '1@plural:count=few', 'ru', '{count} поста')`.
- The forms come from CLDR rules of the target language (php-intl). Exact options (`=0`) that cover all numbers of a category make its slot unnecessary.
- An empty slot is formatted exactly as the variant it falls into; this is checked by tests on several languages.
- A plural with an offset is named with it, `2@plural:guests offset:1=few`: it chooses by another number than a plural over `guests` without one. Before 5.5 it was named without the offset; a form stored under such a key is made again.
- A key with several plurals looks like `5@plural:n=few@plural:p=many`; an empty one falls back to the slot without some of its parts, then to the variant.
- `setTranslate()` accepts only keys of the message and of the language (`UnknownTranslateKeyException` otherwise).
- No database changes: slot keys are ordinary values of `group_translates.key`.

### Translate ICU select

```php
$pattern = '{gender, select, male {He sent} female {She sent} other {They sent}} a message';

echo $translator->translateMessage($pattern, ['gender' => 'female'], 'de', 'en');
// → 'Sie hat eine Nachricht gesendet'
```

### Translate a string with formatting variables

```php
// {price, number, currency} is an ICU variable — the library passes it through untranslated
$pattern = 'Your order of {count, plural, one {# item} other {# items}} totals {total, number, currency}';

echo $translator->translateMessage(
    $pattern,
    ['count' => 3, 'total' => 59.99],
    'fr',
    'en',
);
// → 'Votre commande de 3 articles totalise 59,99 €'
```

### Import a localization file

```php
$json = file_get_contents('translations/messages.en.json');
// {
//   "auth": {
//     "login": "Log in",
//     "errors": {
//       "invalid": "Invalid email or password"
//     }
//   },
//   "cart": {
//     "items": "{count, plural, one {# item in cart} other {# items in cart}}"
//   }
// }

$translator->addFile('json', 'messages', $json, locale: 'en');
// All strings are now registered in the DB.
// No translations are triggered yet.
```

Uploading the file again makes the stored file **equal to the new content**: a changed message points to
its new text, removed keys disappear, a key may turn from a message into a nested object and back.
Messages are shared: every file (and every `translateMessage()` call) with the same text uses one group and
its translations, so changing one file never loses translations used by another, and groups are never
deleted automatically.

### Contexts

One text may have two meanings, "Open" of a menu and "Open" of an order, and two translations in most languages.
A context tells them apart: it is a part of what a translation is stored under, and providers get it. Gettext and
XLIFF files have a place for it; for formats that have not (PHP arrays, JSON) it is given by the keys:

```php
$result = $translator->addFile('json', 'messages', $json, 'en', contexts: [
    'order.status.*' => 'state of an order',
    '*.button' => 'command on a button',
]);

$result->unusedContexts; // patterns no message has: a typo, perhaps
```

`*` is any part of a key, dots included, and the first pattern that fits a key counts. `context:` is that of the whole
file; the two and the one of the message are joined: `"shop / state of an order"`.

A message that gets a new context is translated again, for it. Its old translation made by a provider is not taken
back from a file read with `ImportMode::Changes`: it is what the context was given to correct. That needs the stored
translations; with an empty storage nothing tells who made the text, and it counts as a person's: delete the line from
the translated file once.

### Import ready translations

A file that is already translated (by people or another tool) can be imported as translations of the stored
messages instead of replacing them:

```php
$result = $translator->importTranslations('json', 'messages', $russianJson, locale: 'ru');

$result->imported; // ['auth.login', 'cart.items', …]
$result->skipped;  // ['auth.old' => 'the file has no such message', …]
```

- Texts are matched by keys; the messages themselves stay unchanged and no provider is called.
- A plural translation may have more forms than the message: `{count, plural, one {…} few {…} many {…} other {…}}`
  for an English `one/other` message fills the `few` and `many` form slots of Russian. A form the translation
  does not write stays marked `needsReview`.
- A select option the translation lacks takes its `other` text.
- Skipped, with the reason in `$result->skipped`: keys the file does not have, a message where the file has an
  object (and back), translations selecting on other arguments than the message, unknown arguments, and
  messages that are themselves in that language.
- A file that holds its source language too (XLIFF, PO from an agency) contributes only its translations.
- `addFile()` of such a file stores the source and imports the translations at once; its result lists both.
- From a file of several languages (a String Catalog) every language is taken, or only those in `only:`:
  `importTranslations('xcstrings', 'app', $catalog, 'en', only: ['de'])`.

### Export a translated file

```php
// This triggers translation for any strings not yet in DB for locale 'fr'
$translated = $translator->getFile('json', 'messages', 'fr');
file_put_contents('translations/messages.fr.json', $translated);
// {
//   "auth": {
//     "login": "Se connecter",
//     "errors": {
//       "invalid": "Email ou mot de passe invalide"
//     }
//   },
//   "cart": {
//     "items": "{count, plural, one {# article dans le panier} other {# articles dans le panier}}"
//   }
// }
```

A format that holds a source and a target (XLIFF, PO) gets the source language from the translator, so it is asked
for the target only. A format of all languages takes any number of them: `getFile('xcstrings', 'app', 'de', 'ru')`.

`getFile()` builds the file from the stored texts alone. A file that holds more — comments, states, notes, languages
not asked for, strings that are not translated — is updated instead, from the file as it is in the project:

```php
$catalog = file_get_contents('Localizable.xcstrings');

// the languages the catalog holds, translated where missing; comments, other strings and states stay
file_put_contents('Localizable.xcstrings', $translator->updateFile('xcstrings', 'Localizable', $catalog));

// only German, added if the catalog has no German yet; Japanese and the rest stay as they are
file_put_contents('Localizable.xcstrings', $translator->updateFile('xcstrings', 'Localizable', $catalog, 'de'));
```

`updateFile()` needs a format implementing `MergingFormatterInterface` (`FormatCannotMergeException` otherwise), and a
language for a format of one language: `updateFile('android', 'strings', $ruXml, 'ru')`.

A file made from a template of its own is brought up to date with it, as `msgmerge` updates a `.po` from its `.pot`:
the messages, their order and what the template says of each (notes for translators, references, flags) come from
the template, what only the file says (its header, a translator's comments) stays:

```php
$po = $translator->updateFileFromTemplate('po', 'shop', file_get_contents('shop-de_DE.po'), file_get_contents('shop.pot'), 'de_DE');
```

It needs a format implementing `TemplateMergingFormatterInterface` (`FormatCannotMergeException` otherwise).

A translation the format cannot write — a provider put `|` into a Laravel line, say — does not cost the whole file,
and neither does a text no provider translates (every model broke one of its placeholders). It is left out, as if it
were not translated yet (Laravel then shows the text of its fallback language), the next call asks for it again, and
the rest of the file comes with `UnwritableMessagesException`, which says what was left out and why:

```php
use EugeneErg\IcuI18nTranslator\Exceptions\UnwritableMessagesException;

try {
    $content = $translator->getFile('php', 'lang/cart.php', 'ru');
} catch (UnwritableMessagesException $e) {
    $content = $e->content;          // the file without them
    foreach ($e->messages as $message) {
        // $message->key() "files", $message->locale "ru", $message->reason: the formatter's exception,
        // or TranslationFailedException with the last provider's
    }
}
```

Each translation is then tried alone to find those that fail; a failure no translation has alone (a message of the
source, the file as a whole) is thrown as it was. A request of several texts that every provider fails as a whole is thrown too
(`TranslationFailedException`): they are down or out of their quota, and it is not the texts.

### Browse and edit translations

```php
// List registered string groups (paginated)
$groups = $translator->getGroups(pageSize: 50, page: 1);

foreach ($groups as $group) {
    echo $group->originalPattern . ' [' . $group->locale . "]\n";
}

// Inspect all variants of one group with their current translations
$translates = $translator->getTranslates($group->id, locale: 'fr');
// [
//   '0' => Translate(cases: ['plural' => ['count' => 'one']], pattern: '{count} élément'),
//   '1' => Translate(cases: ['plural' => ['count' => ['one']]], pattern: null),  // missing
//   …plural form slots of the language, see "Plural forms of the target language"
// ]

// Fix a missing translation manually
$translator->setTranslate($group->id, key: '1', locale: 'fr', pattern: '{count} éléments');
// {count} of a plural is stored as {count, number} so the number keeps the format of the language
// an argument the message has not, a mistyped {cuont}, is an IncorrectTransferPatternException

// Remove a translation (e.g., to force re-translation)
$translator->deleteTranslateFromGroup($group->id, key: '0', locale: 'fr');
```

### Multiple translation backends

If you have multiple API keys or want a fallback chain, register several translators. They are tried in order among those whose `canTranslate()` returns `true`, text by text: a text that a provider fails, leaves out or spoils (loses or invents an argument placeholder: the translated `{count}` must come back exactly) goes to the next one, the rest is kept. So does everything when a provider throws, in `canTranslate()` too: a wrong key, a service that is down. If every suitable provider fails, `TranslationFailedException` is thrown with the last failure as `getPrevious()`:

```php
$translator = new Translator(
    // ...
    translators: [
        new DeepLTranslator($deepLClient),    // preferred
        new GoogleTranslator($googleClient),  // fallback
    ],
);
```

The next provider hides the failure of the one before it. Give the translator a PSR-3 logger to learn of an expired key or
a service that is down: `new Translator(…, logger: $logger)` gets a warning with the provider and the reason.

---

### Machine and manual translations

`getTranslates()` tells who made each translation: `machine: true` for providers, `false` for translations
written with `setTranslate()` or imported with `importTranslations()` (and for the message
itself), `null` when the slot has no own translation. Providers only fill empty slots, so they never
overwrite a manual translation: one that a person saves while a provider is still answering stays too.

`getMachineKeys()` lists the keys of a file that wait for a person, for a review:

```php
$translator->getMachineKeys('messages', 'ru');   // ['auth.login', 'cart.items']
```

`importTranslations()` says who the imported texts are from with `mode:`:

| `ImportMode` | Imported texts become |
|---|---|
| `Manual` (default) | manual, all of them: the same text too — importing approves it |
| `Changes` | manual where they differ from the stored text; the same text keeps who made it (a file the translator wrote, read back) |
| `Machine` | machine translations (another tool's); manual ones stay |

A file whose format marks machine translations (`Message::$machine`) decides by its marks, message by message; the
mode applies to the messages it leaves unmarked.

`except:` names keys to leave as they are stored: `importTranslations('json', 'messages', $json, 'ru', except: ['cart.items'])`.

To refresh machine translations — after switching to a better provider, say — remove them; manual ones stay
and the removed ones are translated again when requested:

```php
$translator->deleteMachineTranslations(null, 'ru');          // every message
$translator->deleteMachineTranslations($group->id, 'ru');    // one message
```

A person who checked machine translations approves them: they become manual, their texts stay, and refreshing no
longer removes them (a corrected text is approved with `setTranslate()` or an import):

```php
$translator->approveMachineTranslations(null, 'ru');                // every message
$translator->approveMachineTranslations($group->id, 'ru');          // one message
$translator->approveMachineTranslations($group->id, 'ru', '1@plural:count=few');   // one form
```

### Glossary

Say once how the words of your project are translated:

```php
use EugeneErg\IcuI18nTranslator\Glossary;

$translator = new Translator(
    // …
    glossary: new Glossary(
        keep: ['Acme Pay', 'GitHub'],                                            // the same in every language
        terms: ['checkout' => ['ru' => 'оформление заказа', 'de' => 'Kasse']],   // a translation of their own
    ),
);
```

- **Names** (`keep`) are guaranteed with every provider: a name goes as a placeholder, like an argument, and is put
  back as it was. A provider of whole messages sees the name; an answer without it is not taken.
- **Terms** are a request: a provider gets the terms each text has (`SourceText::$terms`, `SourceMessage::$terms`), and
  only it can write them in the case and the number of the sentence. Language models follow them; a provider with
  glossaries of its own (DeepL, Google Cloud Advanced, Amazon) takes the one you made in its service; the others do not
  know terms.
- Names are found as they are written, terms in any case; both as whole words: "checkouts" is another word. A
  translation for `pt` is for `pt_BR` too, when that has none of its own.
- A changed glossary changes nothing that is translated already. Have the messages of a word translated again:

```php
$translator->deleteMachineTranslationsOfFile('messages', 'ru', ['checkout']);   // those of people stay
$translator->getFile('json', 'messages', 'ru');
```

### Whole messages

A provider that understands ICU — a language model, say — can translate a message whole: every plural
form and select branch at once, agreed with the grammar of the target language, including forms the source
language lacks (Russian `few` and `many` for an English `one`/`other`). It implements
`MessageTranslatorInterface` and goes into the same `translators` list; one object may implement both
interfaces:

```php
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;

final class LlmTranslator implements MessageTranslatorInterface
{
    /** @param array<string, SourceMessage> $messages */
    public function translateMessages(array $messages, string $fromLocale, string $toLocale): array
    {
        // one request for all $messages ($message->message is ICU, $message->context what it is about,
        // $message->note what the file explains, $message->keys its names in the file: "menu.open");
        // return ICU messages in $toLocale by the same ids, leave out what failed
    }

    public function canTranslate(string $toLocale, ?string $fromLocale = null): bool { /* ... */ }
}
```

`getFile()`, `updateFile()` and `translateMessage()` ask these providers first, for the messages that miss
variants in the language. Every answer is checked like an imported translation: the same arguments, the same
selectors, plural forms of the target language. A variant that lost an argument of its own (a `{name}`, or the number
where the form has several) is translated by itself, when there is a provider of texts. An answer that fails the check, is left out or comes from a
provider that throws goes to the next provider of messages, and in the end to the `TranslatorInterface`
providers variant by variant. Answers are stored as machine translations; manual translations of the message
stay. `translateText()` does not use them: plain text has no forms to agree.

The keys tell a model what a short text is where the file explains nothing (PHP arrays, JSON): "Open" under
`menu.open` is a verb. They are a hint and not part of what a translation is stored under: renaming a key keeps the
translation, and one text under several keys has one translation, given all of them; a [context](#contexts) tells such
texts apart. A key that is the text itself (gettext, the JSON files of Laravel) is not given, nor are keys in
`translateMessage()`, which has none.

### Locales

Locales are normalized with php-intl before use, so `EN`, `en`, `en-us`, `en_US` and `EN-us` are one language
(`en` / `en_US`, the ICU spelling; `zh-hant-tw` becomes `zh_Hant_TW`). An empty or malformed locale throws
`InvalidLocaleException`. Data stored before this version under other spellings (`en-US`) has to be updated
to the ICU spelling once, e.g. `UPDATE … SET locale = 'en_US' WHERE locale = 'en-US'`.

---

## Upgrading to 5.x

5.0 reads and writes the storage in lists, and has one way to ask a provider. Nothing changes for those who use
`Translator` with ready packages: update them together. The tables stay as they are.

**Providers.** `TranslatorInterface` is `canTranslate()` and `translate(TranslationRequest $request): TranslationResult`
(see [Providers](#2-providers-translatorinterface)):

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

---

## Exceptions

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

---

## Architecture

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

Read and Write repositories are separate interfaces. This lets you point reads at a read replica and writes at a primary, or use a cache layer for reads only. Inside a transaction the reads have to come from the primary too (Doctrine and Laravel do that by themselves).

Repository contracts worth knowing:

- `WriteTranslateRepositoryInterface::delete()` also removes the group links of the translate and clears it as a source (a cascade / "set null" foreign key does this).
- `ReadTranslateRepositoryInterface::links()` returns the links of groups with their translates; a link with `source_id` is a machine translation.
- `ReadPathRepositoryInterface::listByParentIds()` keeps the order of creation: it is the order of the file.
- Texts are compared exactly, case and spaces included: mind the collation of your database.
- What is there already is not created again and stays as it is: a message, a text, a key of a file.
- `WriteGroupRepositoryInterface::delete()` is never called by the library: groups are shared translation memory.

The services are `@internal`: use them through `Translator`.

---

## Static analysis & tests

```bash
composer check      # pint --test + phpstan (level max, strict rules) + phpunit
composer fix        # apply code style (Laravel Pint, rules in pint.json)
composer coverage   # coverage report (needs pcov or xdebug)
```

The tests run the translator end to end on in-memory repositories (`src/Testing`), which keep the promises of `StoragePromises`
as every storage does. `tests/StorageCallsTest.php` checks
that the number of calls does not grow with the file; `tests/PluralSlotsTest.php` checks the output with php-intl (`EquivalenceChecker` of the parser).

---

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 5.x — LTS | 2026-12-22 | until 6.0 | until 2028-12-22 |
| 4.x | 2026-12-01 | — | until 2027-12-01 |
| 3.x | 2026-12-01 | — | until 2027-06-01 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

## License

MIT