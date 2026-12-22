<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\TranslatorFactory;

use const JSON_UNESCAPED_UNICODE;

/**
 * Providers of whole messages: every form at once, checked, with the variant path behind them.
 *
 * @internal
 */
final class MessageTranslationTest extends TestCase
{
    private const POSTS = '{count, plural, one {# post} other {# posts}}';

    private const POSTS_RU = '{count, plural, one {# пост} few {# поста} many {# постов} other {# поста}}';

    /**
     * the file as assembled: forms equal to "other" fold into it.
     */
    private const POSTS_RU_FILE = '{count, plural, one {# пост} many {# постов} other {# поста}}';

    private const DICTIONARY = [' posts' => ' постов', ' post' => ' пост', 'Hello' => 'Привет'];

    #[Test]
    public function aVariantThatLostAnArgumentIsTranslatedAsAText(): void
    {
        $message = '{n, plural, one {# winner for {name}} other {# winners for {name}}}';
        $model = new CallbackMessageTranslator(static fn (SourceMessage $source): string => '{n, plural, one {# победитель, {name}} few {# победителя, {name}} many {Победители выбраны, {name}} other {# победителя}}');
        $factory = new TranslatorFactory([' winners for ' => ' победителей для '], providers: [$model]);
        $translate = static fn (int $n): string => $factory->translator->translateMessage($message, ['n' => $n, 'name' => 'Ann'], 'ru', 'en');

        $this->assertSame(['1 победитель, Ann', '2 победителя, Ann', '5 победителей для Ann'], array_map($translate, [1, 2, 5]));
    }

    #[Test]
    public function aNumberMayBeLeftOutWhereItIsOne(): void
    {
        $model = new CallbackMessageTranslator(static fn (SourceMessage $source): string => '{n, plural, =0 {Keine Datei} one {Eine Datei} other {# Dateien}}');
        $factory = new TranslatorFactory([], providers: [$model]);
        $message = '{n, plural, =0 {# files} one {# file} other {# files}}';

        $this->assertSame('Eine Datei', $factory->translator->translateMessage($message, ['n' => 1], 'de', 'en'));
        $this->assertSame('Keine Datei', $factory->translator->translateMessage($message, ['n' => 0], 'de', 'en'));
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function fileGetsEveryFormOfTheLanguage(): void
    {
        $store = new InMemoryStore();
        $messages = $this->answering([self::POSTS => self::POSTS_RU]);
        $factory = new TranslatorFactory(self::DICTIONARY, $store, [$messages]);
        $factory->translator->addFile('json', 'm', $this->json(['p' => self::POSTS]), 'en');

        $this->assertSame($this->json(['p' => self::POSTS_RU_FILE]), $factory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame([], $factory->machine->requests, 'no variant was sent');
        $this->assertEquals([['from' => 'en', 'to' => 'ru', 'messages' => ['m1' => new SourceMessage(self::POSTS, keys: ['p'])]]], $messages->requests);

        $translates = $factory->translator->getTranslates($this->group($store, self::POSTS)->id, 'ru');
        $this->assertTrue($translates[1]->machine);
        $this->assertTrue($translates['1@plural:count=few']->machine);
        $this->assertSame('{count, number} поста', $translates['1@plural:count=few']->pattern);
    }

    #[Test]
    public function storedTranslationsAreNotAskedAgain(): void
    {
        $messages = $this->answering([self::POSTS => self::POSTS_RU]);
        $translator = (new TranslatorFactory(self::DICTIONARY, providers: [$messages]))->translator;
        $translator->addFile('json', 'm', $this->json(['p' => self::POSTS, 'q' => self::POSTS]), 'en');
        $translator->getFile('json', 'm', 'ru');
        $translator->getFile('json', 'm', 'ru');

        $this->assertCount(1, $messages->requests);
        $this->assertCount(1, $messages->requests[0]['messages'], 'a message used twice is sent once');
    }

    #[Test]
    public function answerThatDoesNotFitGoesTheVariantPath(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$this->answering([
            self::POSTS => '{count, plural, one {# пост} other {# постов от {author}}}',
            'Hello' => 'Привет {',
        ])]);
        $factory->translator->addFile('json', 'm', $this->json(['p' => self::POSTS, 'h' => 'Hello']), 'en');

        $this->assertSame(
            $this->json(['p' => '{count, plural, one {# пост} other {# постов}}', 'h' => 'Привет']),
            $factory->translator->getFile('json', 'm', 'ru'),
        );
        $this->assertSame(['{0} post', '{0} posts', '2 posts', '5 posts', 'Hello'], $factory->machine->requests, 'the Russian few and many forms go with a number of theirs');
    }

    #[Test]
    public function nextProviderGetsWhatTheFirstDidNotTranslate(): void
    {
        $failing = new CallbackMessageTranslator(static fn (): string => throw new RuntimeException('down'));
        $unable = new CallbackMessageTranslator(static fn (): string => 'Привет', supports: false);
        $partial = $this->answering(['Hello' => 'Здравствуйте']);
        $last = $this->answering([self::POSTS => self::POSTS_RU, 'Hello' => 'Привет']);
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$failing, $unable, $partial, $last]);
        $factory->translator->addFile('json', 'm', $this->json(['p' => self::POSTS, 'h' => 'Hello']), 'en');

        $this->assertSame($this->json(['p' => self::POSTS_RU_FILE, 'h' => 'Здравствуйте']), $factory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame([], $unable->requests);
        $this->assertCount(1, $last->requests[0]['messages'], 'only the message left');
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function providersAfterTheOneThatTranslatedAllAreNotAsked(): void
    {
        $spare = $this->answering([]);
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$this->answering(['Hello' => 'Привет']), $spare]);
        $factory->translator->addFile('json', 'm', $this->json(['h' => 'Hello']), 'en');
        $factory->translator->getFile('json', 'm', 'ru');

        $this->assertSame([], $spare->requests);
    }

    #[Test]
    public function personTranslationsStay(): void
    {
        $store = new InMemoryStore();
        $messages = $this->answering([self::POSTS => self::POSTS_RU]);
        $translator = (new TranslatorFactory(self::DICTIONARY, $store, [$messages]))->translator;
        $translator->addFile('json', 'm', $this->json(['p' => self::POSTS]), 'en');
        $translator->setTranslate($this->group($store, self::POSTS)->id, '0', 'ru', '{count} публикация');

        $this->assertSame(
            $this->json(['p' => '{count, plural, one {# публикация} many {# постов} other {# поста}}']),
            $translator->getFile('json', 'm', 'ru'),
        );
    }

    #[Test]
    public function translateMessageSendsTheWholeMessageWithItsContext(): void
    {
        $messages = $this->answering([self::POSTS => self::POSTS_RU]);
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$messages]);

        $this->assertSame('3 поста', $factory->translator->translateMessage(self::POSTS, ['count' => 3], 'ru', 'en', 'blog'));
        $this->assertSame('5 постов', $factory->translator->translateMessage(self::POSTS, ['count' => 5], 'ru', 'en', 'blog'));
        $this->assertCount(1, $messages->requests);
        $this->assertEquals(new SourceMessage(self::POSTS, 'blog'), array_values($messages->requests[0]['messages'])[0]);
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function translateMessageFallsBackToTheVariant(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$this->answering([])]);

        $this->assertSame('5 постов', $factory->translator->translateMessage(self::POSTS, ['count' => 5], 'ru', 'en'));
        $this->assertSame(['5 posts'], $factory->machine->requests, 'the many form, with a number of its own');
    }

    #[Test]
    public function messageInTheTargetLanguageIsNotSent(): void
    {
        $messages = $this->answering([]);
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$messages]);

        $this->assertSame('Hello', $factory->translator->translateMessage('Hello', [], 'en', 'en'));
        $this->assertSame([], $messages->requests);
    }

    /**
     * @param array<string, string> $answers
     */
    private function answering(array $answers): CallbackMessageTranslator
    {
        return new CallbackMessageTranslator(static fn (SourceMessage $message): string|null => $answers[$message->message] ?? null);
    }

    private function group(InMemoryStore $store, string $pattern): Group
    {
        foreach ($store->groups as $group) {
            if ($group->originalPattern === $pattern) {
                return $group;
            }
        }

        self::fail('no group ' . $pattern);
    }

    /**
     * @param array<string, string> $messages
     */
    private function json(array $messages): string
    {
        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }
}
