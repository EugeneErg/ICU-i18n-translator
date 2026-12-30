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

The core package is what the framework packages wire for you: storage, providers, formats and the `Translator`.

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

## An example

With the DBAL storage, a provider and a format:

```php
use Doctrine\DBAL\DriverManager;
use EugeneErg\DbalIcuI18nTranslator\DbalStorage;
use EugeneErg\JsonFormatterIcuI18nTranslator\JsonFormatter;

$storage = new DbalStorage(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => 'translations.sqlite']));
$storage->schema()->install($storage->connection);          // once: creates the tables

$translator = $storage->translator(
    providers: [$deepL, $google],                           // asked in this order
    formatters: ['json' => new JsonFormatter()],
);

$translator->addFile('json', 'messages', file_get_contents('lang/en.json'), 'en');
file_put_contents('lang/de.json', $translator->getFile('json', 'messages', 'de'));   // what is missing is translated

echo $translator->translateMessage('{count, plural, one {# item} other {# items}}', ['count' => 5], 'fr', 'en');
// → '5 éléments'
```

To try it without a database, `Testing\InMemoryTranslator` keeps everything in memory. Over a storage of your own:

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

## In detail

| | |
|---|---|
| [Files](docs/files.md) | importing, contexts, ready translations, exporting and updating files |
| [Texts and messages from code](docs/messages.md) | `translateText()`, `translateMessage()`, plural forms of each language, locales |
| [Reviewing and editing](docs/review.md) | what a machine made, approving, translating again |
| [Providers](docs/providers.md) | writing one, several in order, whole messages, the glossary |
| [File formats](docs/formats.md) | the ready ones, writing one |
| [Storage](docs/storage.md) | the tables, the repositories and the transaction |
| [Exceptions](docs/exceptions.md) | what is thrown and when |
| [Upgrading](docs/upgrading.md) | from 4.x, 3.x and 2.x |
| [Architecture](docs/architecture.md) | the classes inside, checks and tests |

What changed in each version: [releases](https://github.com/EugeneErg/ICU-i18n-translator/releases).

## Supported versions

| Version | Since | Bug fixes | Security fixes |
|---|---|---|---|
| 5.x — LTS | 2026-12-22 | until 6.0 | until 2028-12-22 |
| 4.x | 2026-12-01 | — | until 2027-12-01 |
| 3.x | 2026-12-01 | — | until 2027-06-01 |

What the rows promise, and how to report a vulnerability: the [support policy](https://github.com/EugeneErg/.github/blob/main/SUPPORT.md) and the [security policy](https://github.com/EugeneErg/.github/blob/main/SECURITY.md).

## License

MIT