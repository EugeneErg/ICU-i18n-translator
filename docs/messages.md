# Texts and messages from code

[← Readme](../README.md)

## Translate plain text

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

## Translate ICU plural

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

## Plural forms of the target language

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

## Translate ICU select

```php
$pattern = '{gender, select, male {He sent} female {She sent} other {They sent}} a message';

echo $translator->translateMessage($pattern, ['gender' => 'female'], 'de', 'en');
// → 'Sie hat eine Nachricht gesendet'
```

## Translate a string with formatting variables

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

## Locales

Locales are normalized with php-intl before use, so `EN`, `en`, `en-us`, `en_US` and `EN-us` are one language
(`en` / `en_US`, the ICU spelling; `zh-hant-tw` becomes `zh_Hant_TW`). An empty or malformed locale throws
`InvalidLocaleException`. Data stored before this version under other spellings (`en-US`) has to be updated
to the ICU spelling once, e.g. `UPDATE … SET locale = 'en_US' WHERE locale = 'en-US'`.
