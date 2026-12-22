<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\FileNotFoundException;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\TranslatorFactory;

use const JSON_UNESCAPED_UNICODE;

/**
 * importTranslations(): a file in another language fills translations.
 *
 * @internal
 */
final class ImportTranslationTest extends TestCase
{
    private const POSTS = '{count, plural, one {# post} other {# posts}}';

    #[Test]
    public function theKeysOfExceptStayAsTheyAreStored(): void
    {
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], ['Hello' => 'Привет', 'Bye' => 'Пока']);
        $translator = $memory->translator;
        $translator->addFile('json', 'm', '{"a":{"hello":"Hello"},"404":"Bye"}', 'en');

        $result = $translator->importTranslations('json', 'm', '{"a":{"hello":"Старый привет"},"404":"Старое пока"}', 'ru', except: ['a.hello', '404']);

        $this->assertSame([[], []], [$result->imported, $result->skipped]);
        $this->assertSame('{"a":{"hello":"Привет"},"404":"Пока"}', $translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['a.hello', '404'], $translator->getMachineKeys('m', 'ru'));
    }

    #[Test]
    public function importsTranslationsByKey(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'machine', 'Bye' => 'machine']);
        $translator = $factory->translator;
        $translator->addFile('json', 'm', $this->json(['a' => 'Hello', 'b' => ['c' => 'Bye']]), 'en');

        $result = $translator->importTranslations('json', 'm', $this->json(['a' => 'Привет', 'b' => ['c' => 'Пока']]), 'ru');

        $this->assertSame(['a', 'b.c'], $result->imported);
        $this->assertSame([], $result->skipped);
        $this->assertSame($this->json(['a' => 'Привет', 'b' => ['c' => 'Пока']]), $translator->getFile('json', 'm', 'ru'));
        $this->assertSame($this->json(['a' => 'Hello', 'b' => ['c' => 'Bye']]), $translator->getFile('json', 'm', 'en'), 'messages unchanged');
        $this->assertSame([], $factory->machine->requests, 'nothing is machine translated');
    }

    #[Test]
    public function extraPluralFormsFillTheFormSlots(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory([], $store))->translator;
        $translator->addFile('json', 'm', $this->json(['p' => self::POSTS]), 'en');
        $russian = '{count, plural, one {# пост} few {# поста} many {# постов} other {# поста}}';

        $translator->importTranslations('json', 'm', $this->json(['p' => $russian]), 'ru');

        // `few` equals `other` in Russian ("поста"), so the compact file omits it
        $this->assertSame(
            $this->json(['p' => '{count, plural, one {# пост} many {# постов} other {# поста}}']),
            $translator->getFile('json', 'm', 'ru'),
        );
        $this->assertSame('2 поста', $translator->translateMessage(self::POSTS, ['count' => 2], 'ru', 'en'));
        $this->assertSame('5 постов', $translator->translateMessage(self::POSTS, ['count' => 5], 'ru', 'en'));
        $this->assertSame('1,5 поста', $translator->translateMessage(self::POSTS, ['count' => 1.5], 'ru', 'en'));
        $translates = $translator->getTranslates($this->group($store)->id, 'ru');
        $this->assertFalse($translates['1@plural:count=few']->needsReview);
        $this->assertSame('{count, number} поста', $translates['1@plural:count=few']->pattern);
    }

    #[Test]
    public function missingFormsStayForReview(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory([], $store))->translator;
        $translator->addFile('json', 'm', $this->json(['p' => self::POSTS]), 'en');

        $translator->importTranslations('json', 'm', $this->json(['p' => '{count, plural, other {# постов}}']), 'ru');

        $translates = $translator->getTranslates($this->group($store)->id, 'ru');
        $this->assertSame('{count, number} постов', $translates[0]->pattern, '`one` of the message falls into `other` of the translation');
        $this->assertSame('{count, number} постов', $translates[1]->pattern);
        $this->assertTrue($translates['1@plural:count=few']->needsReview);
        $this->assertNull($translates['1@plural:count=few']->pattern);
    }

    #[Test]
    public function missingSelectOptionUsesOther(): void
    {
        $translator = (new TranslatorFactory([]))->translator;
        $translator->addFile('json', 'm', $this->json(['g' => '{g, select, male {He} female {She} other {They}}']), 'en');

        $translator->importTranslations('json', 'm', $this->json(['g' => '{g, select, male {Он} other {Они}}']), 'ru');

        $this->assertSame('Они', $translator->translateMessage('{g, select, male {He} female {She} other {They}}', ['g' => 'female'], 'ru', 'en'));
        $this->assertSame('Он', $translator->translateMessage('{g, select, male {He} female {She} other {They}}', ['g' => 'male'], 'ru', 'en'));
    }

    #[Test]
    public function replacesEarlierTranslations(): void
    {
        $factory = new TranslatorFactory(['Hello' => 'Машинный привет']);
        $translator = $factory->translator;
        $translator->addFile('json', 'm', $this->json(['a' => 'Hello']), 'en');
        $this->assertSame($this->json(['a' => 'Машинный привет']), $translator->getFile('json', 'm', 'ru'));

        $translator->importTranslations('json', 'm', $this->json(['a' => 'Привет']), 'ru');

        $this->assertSame($this->json(['a' => 'Привет']), $translator->getFile('json', 'm', 'ru'));
        $this->assertSame('Привет', $translator->translateText('Hello', 'ru', 'en'));
    }

    #[Test]
    public function reportsWhatDoesNotFit(): void
    {
        $translator = (new TranslatorFactory([]))->translator;
        $translator->addFile('json', 'm', $this->json([
            'ok' => 'Hello',
            'branch' => ['x' => 'Hi'],
            'leaf' => 'Bye',
            'selectors' => '{n, plural, one {# day} other {# days}}',
            'arguments' => 'Hello {name}',
        ]), 'en');

        $result = $translator->importTranslations('json', 'm', $this->json([
            'ok' => 'Привет',
            'unknown' => 'Что-то',
            'branch' => 'не объект',
            'leaf' => ['x' => 'не сообщение'],
            'selectors' => '{g, select, f {{n, plural, other {# дней}}} other {# дней}}',
            'arguments' => 'Привет {user}',
        ]), 'ru');

        $this->assertSame(['ok'], $result->imported);
        $this->assertSame([
            'unknown' => 'the file has no such message',
            'branch' => 'the file has no such message',
            'leaf' => 'the file has no such object',
            'selectors' => 'the selectors of the translation differ from the message',
            'arguments' => 'unknown arguments: user',
        ], $result->skipped);
    }

    #[Test]
    public function sameLanguageIsNotATranslation(): void
    {
        $translator = (new TranslatorFactory([]))->translator;
        $translator->addFile('json', 'm', $this->json(['a' => 'Hello']), 'en');

        $result = $translator->importTranslations('json', 'm', $this->json(['a' => 'Hi']), 'en');

        $this->assertSame(['a' => 'the message itself is in this language'], $result->skipped);
        $this->assertSame($this->json(['a' => 'Hello']), $translator->getFile('json', 'm', 'en'));
    }

    #[Test]
    public function translationNeedsTheFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        (new TranslatorFactory([]))->translator->importTranslations('json', 'missing', $this->json(['a' => 'x']), 'ru');
    }

    #[Test]
    public function replacingReportsEveryKey(): void
    {
        $result = (new TranslatorFactory([]))->translator->addFile('json', 'm', $this->json(['a' => 'A', 'b' => ['c' => 'C']]), 'en');

        $this->assertSame(['a', 'b.c'], $result->imported);
        $this->assertSame([], $result->skipped);
    }

    private function group(InMemoryStore $store): Group
    {
        $group = reset($store->groups);
        $this->assertInstanceOf(Group::class, $group);

        return $group;
    }

    /**
     * @param array<string, mixed> $messages
     */
    private function json(array $messages): string
    {
        return (string) json_encode($messages, JSON_UNESCAPED_UNICODE);
    }
}
