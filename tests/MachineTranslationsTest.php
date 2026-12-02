<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\ValueObjects\GroupId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\TranslatorFactory;

/**
 * Machine translations are visible as such and can be refreshed without losing manual ones.
 *
 * @internal
 */
final class MachineTranslationsTest extends TestCase
{
    private const POSTS = '{count, plural, one {# post} other {# posts}}';

    private const DICTIONARY = [' posts' => ' постов', ' post' => ' пост', 'Hello' => 'Привет', 'Bye' => 'Пока'];

    #[Test]
    public function translatesTellWhoMadeThem(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"p":"' . self::POSTS . '"}', 'en');
        $translator->getFile('json', 'm', 'ru');
        $group = $this->group($store, self::POSTS);
        $translator->setTranslate($group->id, '0', 'ru', '{count} публикация');

        $ru = $translator->getTranslates($group->id, 'ru');
        $this->assertFalse($ru[0]->machine, 'set by a person');
        $this->assertTrue($ru[1]->machine, 'machine translated');
        $this->assertNull($ru['1@plural:count=few']->machine, 'no own translation');

        $en = $translator->getTranslates($group->id, 'en');
        $this->assertFalse($en[0]->machine, 'the message itself');
    }

    #[Test]
    public function importedTranslationsAreManual(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello"}', 'en');
        $translator->importTranslations('json', 'm', '{"a":"Здравствуйте"}', 'ru');

        $this->assertFalse($translator->getTranslates($this->group($store, 'Hello')->id, 'ru')[0]->machine);
    }

    #[Test]
    public function readingBackAWrittenFileKeepsWhoMadeTheTexts(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello","b":"Bye"}', 'en');
        $written = $translator->getFile('json', 'm', 'ru');
        $translator->importTranslations('json', 'm', str_replace('Пока', 'До свидания', $written), 'ru');

        $this->assertTrue($translator->getTranslates($this->group($store, 'Hello')->id, 'ru')[0]->machine, 'the same text: still the machine\'s');
        $this->assertFalse($translator->getTranslates($this->group($store, 'Bye')->id, 'ru')[0]->machine, 'changed by a person');
    }

    #[Test]
    public function refreshingRemovesOnlyMachineTranslations(): void
    {
        $store = new InMemoryStore();
        $factory = new TranslatorFactory(self::DICTIONARY, $store);
        $translator = $factory->translator;
        $translator->addFile('json', 'm', '{"a":"Hello","b":"Bye"}', 'en');
        $translator->getFile('json', 'm', 'ru');
        $translator->getFile('json', 'm', 'de');
        $translator->setTranslate($this->group($store, 'Hello')->id, '0', 'ru', 'Здравствуйте');

        $this->assertSame(1, $translator->deleteMachineTranslations(null, 'RU'));

        $this->assertSame('{"a":"Здравствуйте","b":"Пока"}', $translator->getFile('json', 'm', 'ru'), '"Bye" is translated again');
        $this->assertSame(['Hello', 'Bye', 'Hello', 'Bye', 'Bye'], $factory->machine->requests);
        $this->assertSame(0, $translator->deleteMachineTranslations(null, 'en'), 'the messages themselves are never removed');
    }

    #[Test]
    public function refreshingOneGroup(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello","b":"Bye"}', 'en');
        $translator->getFile('json', 'm', 'ru');

        $this->assertSame(1, $translator->deleteMachineTranslations($this->group($store, 'Bye')->id, 'ru'));
        $this->assertNull($translator->getTranslates($this->group($store, 'Bye')->id, 'ru')[0]->pattern);
        $this->assertSame('Привет', $translator->getTranslates($this->group($store, 'Hello')->id, 'ru')[0]->pattern);
    }

    #[Test]
    public function refreshingAnUnknownGroup(): void
    {
        $this->expectException(GroupNotFoundException::class);

        (new TranslatorFactory([]))->translator->deleteMachineTranslations(new GroupId('missing'), 'ru');
    }

    #[Test]
    public function refreshingWalksAllPages(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory([], $store))->translator;
        $messages = [];

        for ($i = 0; $i < 501; ++$i) {
            $messages['k' . $i] = 'text ' . $i;
        }

        $translator->addFile('json', 'm', (string) json_encode($messages), 'en');
        $translator->getFile('json', 'm', 'ru');

        $this->assertSame(501, $translator->deleteMachineTranslations(null, 'ru'));
    }

    private function group(InMemoryStore $store, string $pattern): Group
    {
        foreach ($store->groups as $group) {
            if ($group->originalPattern === $pattern) {
                return $group;
            }
        }

        self::fail('No group for ' . $pattern);
    }
}
