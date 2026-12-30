# Providers

[← Readme](../README.md)

## Writing one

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

## Several in order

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

## Whole messages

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
translation, and one text under several keys has one translation, given all of them; a [context](files.md#contexts) tells such
texts apart. A key that is the text itself (gettext, the JSON files of Laravel) is not given, nor are keys in
`translateMessage()`, which has none.

## Glossary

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
