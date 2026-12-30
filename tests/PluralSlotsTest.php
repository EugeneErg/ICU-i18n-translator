<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Exceptions\IncorrectTransferPatternException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnknownTranslateKeyException;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use EugeneErg\ICUMessageFormatParser\Assembler\TreeCasesAssembler;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Cases;
use EugeneErg\ICUMessageFormatParser\Parser;
use EugeneErg\ICUMessageFormatParser\Verification\EquivalenceChecker;
use LogicException;
use NumberFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\TranslatorFactory;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;
use const PHP_EOL;

/**
 * Plural forms of the target language that the source message does not have.
 *
 * @internal
 */
final class PluralSlotsTest extends TestCase
{
    private const POSTS = '{count, plural, one {# post} other {# posts}}';

    private const DICTIONARY = [' posts' => ' постов', ' post' => ' пост', '2 posts' => '2 поста', '5 posts' => '5 постов'];

    /**
     * A plural that does not show its number: its forms cannot be written with one.
     */
    private const WORDS = '{count, plural, one {one post} other {many posts}}';

    private const WORDS_DICTIONARY = ['one post' => 'один пост', 'many posts' => 'много постов'];

    #[Test]
    public function fewAndManyFormsAreTranslatedWithANumberOfTheirs(): void
    {
        $store = new InMemoryStore();
        $factory = new TranslatorFactory(self::DICTIONARY, $store);
        $factory->translator->addFile('json', 'messages', $this->json(self::POSTS), 'en');

        $this->assertSame(
            $this->json('{count, plural, one {# пост} few {# поста} other {# постов}}'),
            $factory->translator->getFile('json', 'messages', 'ru'),
            'many is "5 постов", as other: one form in the file',
        );
        $this->assertSame(['{0} post', '{0} posts', '2 posts', '5 posts'], $factory->machine->requests);

        $few = $factory->translator->getTranslates($this->group($store)->id, 'ru')['1@plural:count=few'];
        $this->assertSame('{count, number} поста', $few->pattern);
        $this->assertTrue($few->machine, 'a machine translation, for review as any');
    }

    #[Test]
    public function aFormWhoseNumberTheTranslationLostKeepsItsVariant(): void
    {
        // the provider writes 2 as a word: the number cannot be put back
        $factory = new TranslatorFactory(['2 posts' => 'два поста'] + self::DICTIONARY);
        $factory->translator->addFile('json', 'messages', $this->json(self::POSTS), 'en');

        $this->assertSame(
            $this->json('{count, plural, one {# пост} other {# постов}}'),
            $factory->translator->getFile('json', 'messages', 'ru'),
        );
        $this->assertSame(['{0} post', '{0} posts', '2 posts', '5 posts'], $factory->machine->requests);

        $factory->translator->getFile('json', 'messages', 'ru');
        $this->assertSame(['{0} post', '{0} posts', '2 posts', '5 posts', '2 posts'], $factory->machine->requests, 'the empty form is asked again');
    }

    #[Test]
    public function fileIsUnchangedWhileSlotsAreEmpty(): void
    {
        $factory = new TranslatorFactory(self::WORDS_DICTIONARY);
        $translator = $factory->translator;
        $machine = $factory->machine;
        $translator->addFile('json', 'messages', $this->json(self::WORDS), 'en');

        $this->assertSame($this->json('{count, plural, one {один пост} other {много постов}}'), $translator->getFile('json', 'messages', 'ru'));
        $this->assertSame(['one post', 'many posts'], $machine->requests, 'a form without its number is not sent');
    }

    #[Test]
    public function listsFormSlotsForReview(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::WORDS_DICTIONARY, $store))->translator;
        $translator->addFile('json', 'messages', $this->json(self::WORDS), 'en');
        $translator->getFile('json', 'messages', 'ru');

        $translates = $translator->getTranslates($this->group($store)->id, 'ru');

        $this->assertSame(['0', '1', '1@plural:count=few', '1@plural:count=many'], array_map('strval', array_keys($translates)));
        $this->assertSame('много постов', $translates[1]->pattern);
        $this->assertFalse($translates[1]->needsReview);
        $few = $translates['1@plural:count=few'];
        $this->assertNull($few->pattern);
        $this->assertSame('1', $few->inheritedFrom);
        $this->assertTrue($few->needsReview);
        $this->assertSame('few', $few->cases['plural']['count']);
    }

    #[Test]
    public function filledSlotIsUsedForItsForm(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'messages', $this->json(self::POSTS), 'en');
        $translator->getFile('json', 'messages', 'ru');
        $group = $this->group($store);

        $translator->setTranslate($group->id, '1@plural:count=few', 'ru', '{count} поста');

        $this->assertSame(
            $this->json('{count, plural, one {# пост} few {# поста} other {# постов}}'),
            $translator->getFile('json', 'messages', 'ru'),
        );
        $this->assertSame('2 поста', $translator->translateMessage(self::POSTS, ['count' => 2], 'ru', 'en'));
        $this->assertSame('22 поста', $translator->translateMessage(self::POSTS, ['count' => 22], 'ru', 'en'));
        $this->assertSame('5 постов', $translator->translateMessage(self::POSTS, ['count' => 5], 'ru', 'en'));
        $this->assertSame('21 пост', $translator->translateMessage(self::POSTS, ['count' => 21], 'ru', 'en'));

        $few = $translator->getTranslates($group->id, 'ru')['1@plural:count=few'];
        $this->assertSame('{count, number} поста', $few->pattern);
        $this->assertFalse($few->needsReview);
    }

    #[Test]
    public function numbersAreFormattedForTheLanguage(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $russian = new NumberFormatter('ru', NumberFormatter::DECIMAL);

        $this->assertSame($russian->format(1000) . ' постов', $translator->translateMessage(self::POSTS, ['count' => 1000], 'ru', 'en'));
        $this->assertSame('1,000 posts', $translator->translateMessage(self::POSTS, ['count' => 1000], 'en', 'en'));

        // a hand-written {count} is stored as {count, number} too
        $translator->setTranslate($this->group($store)->id, '1@plural:count=few', 'ru', '{count} поста');
        $this->assertSame($russian->format(1002) . ' поста', $translator->translateMessage(self::POSTS, ['count' => 1002], 'ru', 'en'));
    }

    #[Test]
    public function handWrittenNumberOfAPluralWithOffsetKeepsTheOffset(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory([' others' => ' других'], $store))->translator;
        $message = '{n, plural, offset:1 =0 {nobody} one {you and # other} other {you and # others}}';
        $translator->translateMessage($message, ['n' => 0], 'ru', 'en');
        $group = $this->group($store);

        // # = n − 1 = 4 is Russian `few`; variant 2 is `other`
        $translator->setTranslate($group->id, '2@plural:n offset:1=few', 'ru', 'вы и {n} других');

        $this->assertSame('вы и 4 других', $translator->translateMessage($message, ['n' => 5], 'ru', 'en'));
    }

    /**
     * "Bob and # others" counts one less than "# likes": each has forms of its own.
     */
    #[Test]
    public function pluralsWithAnOffsetAndWithoutChooseOnTheirOwn(): void
    {
        $message = '{n, plural, offset:1 one {Bob and # other} other {Bob and # others}}: {n, plural, one {# like} other {# likes}}';
        $factory = new TranslatorFactory(['Bob and ' => 'Боб и ', ' others: ' => ' других: ', ' other: ' => ' другой: ', ' likes' => ' лайков', ' like' => ' лайк']);
        $translator = $factory->translator;

        $this->assertSame('Bob and 1 other: 2 likes', $translator->translateMessage($message, ['n' => 2], 'en', 'en'));
        $this->assertSame('Bob and 0 others: 1 like', $translator->translateMessage($message, ['n' => 1], 'en', 'en'));

        $group = $this->group($factory->store);
        $few = array_values(array_filter(
            array_map('strval', array_keys($translator->getTranslates($group->id, 'ru'))),
            static fn (string $slot): bool => str_ends_with($slot, '@plural:n=few'),
        ));
        $this->assertNotSame([], $few);

        foreach ($few as $slot) {
            $translator->setTranslate($group->id, $slot, 'ru', 'Боб и другие: {n} лайка');
        }

        $this->assertSame('Боб и другие: 3 лайка', $translator->translateMessage($message, ['n' => 3], 'ru', 'en'));
        $this->assertStringEndsWith(': 5 лайков', $translator->translateMessage($message, ['n' => 5], 'ru', 'en'));
    }

    #[Test]
    public function translateMessageTranslatesTheFormItNeeds(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $translator = $factory->translator;

        $this->assertSame('22 поста', $translator->translateMessage(self::POSTS, ['count' => 22], 'ru', 'en'));
        $this->assertSame('5 постов', $translator->translateMessage(self::POSTS, ['count' => 5], 'ru', 'en'));
        $this->assertSame('24 поста', $translator->translateMessage(self::POSTS, ['count' => 24], 'ru', 'en'));
        $this->assertSame(['2 posts', '5 posts'], $factory->machine->requests, 'each form once, with a number of its own');
    }

    #[Test]
    public function aMessageInItsOwnLanguageIsNotSentForItsForms(): void
    {
        $factory = new TranslatorFactory([]);
        $message = '{count, plural, one {# пост} other {# постов}}';

        // the message lacks `few`: in Russian it stays as written, the provider is not asked
        $this->assertSame('2 постов', $factory->translator->translateMessage($message, ['count' => 2], 'ru', 'ru'));
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function translateMessageFallsBackToTheVariant(): void
    {
        $factory = new TranslatorFactory(self::WORDS_DICTIONARY);
        $translator = $factory->translator;
        $machine = $factory->machine;

        $this->assertSame('много постов', $translator->translateMessage(self::WORDS, ['count' => 22], 'ru', 'en'));
        $this->assertSame('много постов', $translator->translateMessage(self::WORDS, ['count' => 5], 'ru', 'en'));
        $this->assertSame(['many posts'], $machine->requests, 'the form slot reuses the translation of its variant');
    }

    #[Test]
    public function newLanguageReusesTheSourceVariants(): void
    {
        $factory = new TranslatorFactory(self::WORDS_DICTIONARY);
        $translator = $factory->translator;

        $this->assertSame('много постов', $translator->translateMessage(self::WORDS, ['count' => 2], 'ru', 'en'));
        // the group exists, Polish has no translation yet: the slot falls back, the variant is translated
        $this->assertSame('много постов', $translator->translateMessage(self::WORDS, ['count' => 2], 'pl', 'en'));
        $translator->addFile('json', 'messages', $this->json(self::WORDS), 'en');
        $this->assertSame($this->json('{count, plural, one {один пост} other {много постов}}'), $translator->getFile('json', 'messages', 'pl'));
        $this->assertSame(['many posts', 'many posts', 'one post'], $factory->machine->requests);
    }

    #[Test]
    public function rejectsUnknownKeys(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'messages', $this->json(self::POSTS), 'en');

        $this->expectException(UnknownTranslateKeyException::class);
        $this->expectExceptionMessage('Unknown translate key "1@plural:count=few" for locale "en".');

        // English has no `few`
        $translator->setTranslate($this->group($store)->id, '1@plural:count=few', 'en', '{count} posts');
    }

    #[Test]
    public function rejectsTypos(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'messages', $this->json(self::POSTS), 'en');

        $this->expectException(UnknownTranslateKeyException::class);

        $translator->setTranslate($this->group($store)->id, '1@plural:count=fiew', 'ru', '{count} поста');
    }

    /**
     * A mistyped argument would be shown to people as "{nmae}".
     */
    #[Test]
    public function translationWithAnArgumentTheMessageHasNotIsRefused(): void
    {
        $factory = new TranslatorFactory([]);
        $factory->translator->addFile('json', 'm', '{"hi":"{g, select, male {Mr {name}} other {{name}}}"}', 'en');
        $group = $factory->translator->getGroups(1)[0];
        $factory->translator->setTranslate($group->id, '1', 'ru', '{name} ({g})');

        try {
            $factory->translator->setTranslate($group->id, '0', 'ru', 'Г-н {nmae} и {other}');
            self::fail('Exception expected');
        } catch (IncorrectTransferPatternException $exception) {
            $this->assertSame('The message has no arguments {nmae}, {other}.', $exception->getMessage());
        }

        $this->assertNull($factory->translator->getTranslates($group->id, 'ru')[0]->machine);
    }

    #[Test]
    public function setTranslateNeedsAnExistingGroup(): void
    {
        $this->expectException(GroupNotFoundException::class);

        (new TranslatorFactory([]))->translator->setTranslate(new GroupId('missing'), '0', 'ru', 'x');
    }

    /**
     * Until somebody fills a form slot, every number must be formatted exactly as
     * with the message rebuilt on the original variator (the behaviour before slots).
     */
    #[DataProvider('provideEmptySlotsKeepTheFormattedTextCases')]
    #[Test]
    public function emptySlotsKeepTheFormattedText(string $template, string $locale): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(['item' => 'элемент', 'page' => 'страница'], $store))->translator;
        $translator->addFile('json', 'messages', $this->json($template), 'en');

        /** @var array{m: string} $file */
        $file = json_decode($translator->getFile('json', 'messages', $locale), true, 512, JSON_THROW_ON_ERROR);

        $previous = $locale === 'en' ? $template : $this->previousScheme($store, $locale); // the source language returns the template
        $difference = (new EquivalenceChecker())->firstDifference($previous, $file['m'], $locale);
        $this->assertNull($difference, $file['m'] . PHP_EOL . $difference?->describe());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideEmptySlotsKeepTheFormattedTextCases(): iterable
    {
        $templates = [
            'one/other' => '{n, plural, one {# item} other {# items}}',
            'exact zero' => '{n, plural, =0 {no items} one {# item} other {# items}}',
            'with select' => '{g, select, f {She} other {He}} has {n, plural, one {# item} other {# items}}',
            'two plurals' => '{n, plural, one {# item} other {# items}} on {p, plural, one {# page} other {# pages}}',
            'offset' => '{n, plural, offset:1 =0 {nobody} =1 {you} one {you and # other} other {you and # others}}',
            'ordinal' => '{n, selectordinal, one {#st} two {#nd} few {#rd} other {#th}} item',
        ];

        foreach ($templates as $name => $template) {
            foreach (['ru', 'pl', 'ar', 'fr', 'en'] as $locale) {
                yield $name . ' → ' . $locale => [$template, $locale];
            }
        }
    }

    private function previousScheme(InMemoryStore $store, string $locale): string
    {
        $parser = new Parser();
        $group = $this->group($store);
        $cases = $parser->typesToCases($parser->parse($group->originalPattern));
        $translates = [];

        foreach ((new InMemoryTranslateRepository($store))->links([$group->id], [$locale]) as $link) {
            $translates[$link->key] = $link->translate;
        }

        $variants = [];

        foreach (array_keys($cases->types) as $key) {
            $variants[$key] = $parser->parse($translates[$key]->pattern ?? throw new LogicException('Missing ' . $key));
            $this->assertFalse(SlotKey::isDerived((string) $key));
        }

        return (string) $parser->casesToTypes(new Cases($variants, $cases->variator), new TreeCasesAssembler());
    }

    private function group(InMemoryStore $store): Group
    {
        $group = reset($store->groups);
        $this->assertInstanceOf(Group::class, $group);

        return $group;
    }

    private function json(string $message): string
    {
        return (string) json_encode(['m' => $message], JSON_UNESCAPED_UNICODE);
    }
}
