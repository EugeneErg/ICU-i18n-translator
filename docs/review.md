# Reviewing and editing translations

[← Readme](../README.md)

## Browse and edit translations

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

## Machine and manual translations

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
