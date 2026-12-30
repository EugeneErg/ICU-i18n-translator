# Files

[← Readme](../README.md)

## Import a localization file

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

## Contexts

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

## Import ready translations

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

## Export a translated file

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
