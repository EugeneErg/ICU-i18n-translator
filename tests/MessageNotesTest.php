<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\NotedJsonFormatter;

use const JSON_UNESCAPED_UNICODE;

/**
 * What a file says about its messages: a context that tells apart the same text, a note for a translator.
 *
 * @internal
 */
final class MessageNotesTest extends TestCase
{
    private const DICTIONARY = ['Open' => 'Открыть', 'Save' => 'Сохранить'];

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param list<CallbackMessageTranslator> $providers
     */
    private static function translator(InMemoryStore $store = new InMemoryStore(), array $providers = []): InMemoryTranslator
    {
        return new InMemoryTranslator(['json' => new NotedJsonFormatter()], self::DICTIONARY, $providers, $store);
    }

    #[Test]
    public function contextTellsApartTheSameText(): void
    {
        $store = new InMemoryStore();
        $translator = self::translator($store)->translator;
        $translator->addFile('json', 'm', self::json([
            'menu' => ['message' => 'Open', 'context' => 'menu'],
            'status' => ['message' => 'Open', 'context' => 'status'],
            'plain' => 'Open',
            'empty' => ['message' => 'Open', 'context' => ''],
        ]), 'en', 'app');

        $contexts = array_map(static fn ($group): string|null => $group->context, array_values($store->groups));

        $this->assertSame(['app / menu', 'app / status', 'app'], $contexts);
    }

    #[Test]
    public function contextOfTheMessageAloneWhenTheFileHasNone(): void
    {
        $store = new InMemoryStore();
        self::translator($store)->translator->addFile('json', 'm', self::json(['a' => ['message' => 'Open', 'context' => 'menu']]), 'en');

        $this->assertSame('menu', array_values($store->groups)[0]->context);
    }

    #[Test]
    public function notesComeBackOnExport(): void
    {
        $translator = self::translator()->translator;
        $translator->addFile('json', 'm', self::json(['a' => ['message' => 'Save', 'note' => 'A button'], 'b' => 'Open']), 'en');

        $this->assertSame(
            self::json(['a' => ['message' => 'Сохранить', 'note' => 'A button'], 'b' => 'Открыть']),
            $translator->getFile('json', 'm', 'ru'),
        );
    }

    #[Test]
    public function changingANoteKeepsTheTranslations(): void
    {
        $memory = self::translator();
        $memory->translator->addFile('json', 'm', self::json(['a' => ['message' => 'Save', 'note' => 'A button']]), 'en');
        $memory->translator->getFile('json', 'm', 'ru');
        $memory->translator->addFile('json', 'm', self::json(['a' => ['message' => 'Save', 'note' => 'The save button']]), 'en');

        $this->assertSame(self::json(['a' => ['message' => 'Сохранить', 'note' => 'The save button']]), $memory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['Save'], $memory->machine->requests);
    }

    #[Test]
    public function providersOfMessagesGetEveryNoteOfAMessage(): void
    {
        $messages = new CallbackMessageTranslator(static fn (): string|null => null);
        $translator = self::translator(providers: [$messages])->translator;
        $translator->addFile('json', 'm', self::json([
            'a' => ['message' => 'Save', 'note' => 'A button'],
            'b' => ['message' => 'Save', 'note' => 'A menu item'],
            'c' => ['message' => 'Save', 'note' => 'A button'],
            'd' => 'Save',
            'e' => 'Open',
        ]), 'en', 'editor');
        $translator->getFile('json', 'm', 'ru');

        $this->assertEquals(
            ['m1' => new SourceMessage('Save', 'editor', "A button\nA menu item"), 'm2' => new SourceMessage('Open', 'editor')],
            $messages->requests[0]['messages'],
        );
    }
}
