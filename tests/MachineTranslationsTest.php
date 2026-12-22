<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\Exceptions\GroupNotFoundException;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Translator;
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
        $this->assertTrue($ru['1@plural:count=few']->machine, 'machine translated with a number of the form');

        $en = $translator->getTranslates($group->id, 'en');
        $this->assertFalse($en[0]->machine, 'the message itself');
    }

    #[Test]
    public function theKeysOfAFileAPersonHasToReview(): void
    {
        $factory = new TranslatorFactory(['One' => 'Один', 'Two' => 'Два']);
        $factory->translator->addFile('json', 'm', '{"a":{"b":"One"},"c":"Two","d":"Three"}', 'en');
        $this->assertSame([], $factory->translator->getMachineKeys('m', 'ru'));

        $factory->translator->getFile('json', 'm', 'ru');
        $factory->translator->importTranslations('json', 'm', '{"d":"Три"}', 'ru');

        $this->assertSame(['a.b', 'c'], $factory->translator->getMachineKeys('m', 'RU'));
        $this->assertSame([], $factory->translator->getMachineKeys('m', 'en'));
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
    public function importingTheSameTextApprovesIt(): void
    {
        [$translator, $hello, $bye, $written] = $this->written();
        $translator->importTranslations('json', 'm', $written, 'ru');

        $this->assertFalse($translator->getTranslates($hello, 'ru')[0]->machine);
        $this->assertFalse($translator->getTranslates($bye, 'ru')[0]->machine);
    }

    #[Test]
    public function importingChangesMakesManualOnlyWhatChanged(): void
    {
        [$translator, $hello, $bye, $written] = $this->written();
        $translator->importTranslations('json', 'm', str_replace('Пока', 'До свидания', $written), 'ru', mode: ImportMode::Changes);

        $this->assertTrue($translator->getTranslates($hello, 'ru')[0]->machine, 'the same text keeps who made it');
        $this->assertFalse($translator->getTranslates($bye, 'ru')[0]->machine);
        $this->assertSame('До свидания', $translator->getTranslates($bye, 'ru')[0]->pattern);
    }

    #[Test]
    public function machineImportsStayMachineAndKeepWhatAPersonWrote(): void
    {
        [$translator, $hello, $bye] = $this->written();
        $translator->setTranslate($bye, '0', 'ru', 'До встречи');
        $translator->importTranslations('json', 'm', '{"a":"Здравствуй","b":"Бывай"}', 'ru', mode: ImportMode::Machine);

        $this->assertSame('Здравствуй', $translator->getTranslates($hello, 'ru')[0]->pattern, 'a machine text is replaced');
        $this->assertTrue($translator->getTranslates($hello, 'ru')[0]->machine);
        $this->assertSame('До встречи', $translator->getTranslates($bye, 'ru')[0]->pattern, 'a person\'s stays');
        $this->assertFalse($translator->getTranslates($bye, 'ru')[0]->machine);
    }

    #[Test]
    public function machineImportsFillEmptySlots(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory([], $store))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello"}', 'en');
        $translator->importTranslations('json', 'm', '{"a":"Привет"}', 'ru', mode: ImportMode::Machine);

        $translate = $translator->getTranslates($this->group($store, 'Hello')->id, 'ru')[0];
        $this->assertSame('Привет', $translate->pattern);
        $this->assertTrue($translate->machine);
    }

    #[Test]
    public function approvedTranslationsBecomeManualAndKeepTheirTexts(): void
    {
        [$translator, $hello, $bye] = $this->written();

        $this->assertSame(1, $translator->approveMachineTranslations($hello, 'RU'));
        $this->assertSame(0, $translator->approveMachineTranslations($hello, 'ru'), 'nothing left to approve');
        $this->assertSame(0, $translator->approveMachineTranslations($hello, 'en'), 'the message itself');

        $this->assertSame('Привет', $translator->getTranslates($hello, 'ru')[0]->pattern);
        $this->assertFalse($translator->getTranslates($hello, 'ru')[0]->machine);
        $this->assertTrue($translator->getTranslates($bye, 'ru')[0]->machine);
        $this->assertSame(1, $translator->deleteMachineTranslations(null, 'ru'), 'only "Bye" goes');
    }

    #[Test]
    public function approvingEverythingOrOneSlot(): void
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"p":"' . self::POSTS . '","b":"Bye"}', 'en');
        $translator->getFile('json', 'm', 'ru');
        $posts = $this->group($store, self::POSTS)->id;

        $this->assertSame(1, $translator->approveMachineTranslations($posts, 'ru', '0'));
        $this->assertFalse($translator->getTranslates($posts, 'ru')[0]->machine);
        $this->assertTrue($translator->getTranslates($posts, 'ru')[1]->machine);
        $this->assertSame(4, $translator->approveMachineTranslations(null, 'ru'), 'the other, few and many forms and "Bye"');
        $this->assertSame(0, $translator->deleteMachineTranslations(null, 'ru'));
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

    /**
     * A file "a": Hello, "b": Bye written in Russian by the provider.
     *
     * @return array{Translator, GroupId, GroupId, string}
     */
    private function written(): array
    {
        $store = new InMemoryStore();
        $translator = (new TranslatorFactory(self::DICTIONARY, $store))->translator;
        $translator->addFile('json', 'm', '{"a":"Hello","b":"Bye"}', 'en');
        $written = $translator->getFile('json', 'm', 'ru');

        return [$translator, $this->group($store, 'Hello')->id, $this->group($store, 'Bye')->id, $written];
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
