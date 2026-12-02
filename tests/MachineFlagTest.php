<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\ImportMode;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\MarkedJsonFormatter;

use const JSON_UNESCAPED_UNICODE;

/**
 * Files that mark machine translations: the mark goes out on export and decides on import.
 *
 * @internal
 */
final class MachineFlagTest extends TestCase
{
    private const POSTS = '{count, plural, one {# post} other {# posts}}';

    private const DICTIONARY = [' posts' => ' постов', ' post' => ' пост', 'Hello' => 'Привет', 'Bye' => 'Пока'];

    private InMemoryStore $store;

    private Translator $translator;

    protected function setUp(): void
    {
        $this->store = new InMemoryStore();
        $this->translator = (new InMemoryTranslator(['json' => new MarkedJsonFormatter()], self::DICTIONARY, store: $this->store))->translator;
        $this->translator->addFile('json', 'm', self::json(['h' => 'Hello', 'b' => 'Bye', 'p' => self::POSTS]), 'en');
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    #[Test]
    public function exportMarksWhatAProviderMade(): void
    {
        $this->translator->getFile('json', 'm', 'ru');
        $this->translator->setTranslate($this->group('Bye')->id, '0', 'ru', 'До встречи');
        $this->translator->setTranslate($this->group(self::POSTS)->id, '0', 'ru', '{count} публикация');

        $this->assertSame(
            self::json([
                'h' => ['message' => 'Привет', 'machine' => true],
                'b' => ['message' => 'До встречи', 'machine' => false],
                'p' => ['message' => '{count, plural, one {# публикация} other {# постов}}', 'machine' => true],
            ]),
            $this->translator->getFile('json', 'm', 'ru'),
        );
        $this->assertSame(self::json(['h' => 'Hello', 'b' => 'Bye', 'p' => self::POSTS]), $this->translator->getFile('json', 'm', 'en'), 'the messages themselves are not marked');
    }

    #[Test]
    public function aClearedMarkApprovesTheSameText(): void
    {
        $this->translator->getFile('json', 'm', 'ru');
        $this->translator->importTranslations('json', 'm', self::json(['h' => ['message' => 'Привет', 'machine' => false]]), 'ru', mode: ImportMode::Changes);

        $this->assertFalse($this->machine('Hello'));
        $this->assertTrue($this->machine('Bye'));
    }

    #[Test]
    public function aMarkKeepsATextMachineWhateverTheMode(): void
    {
        $this->translator->setTranslate($this->group('Bye')->id, '0', 'ru', 'До встречи');
        $this->translator->importTranslations('json', 'm', self::json([
            'h' => ['message' => 'Здравствуй', 'machine' => true],
            'b' => ['message' => 'Пока-пока', 'machine' => true],
        ]), 'ru');

        $this->assertTrue($this->machine('Hello'));
        $this->assertSame('Здравствуй', $this->translator->getTranslates($this->group('Hello')->id, 'ru')[0]->pattern);
        $this->assertFalse($this->machine('Bye'), 'a person\'s translation stays');
    }

    #[Test]
    public function withoutAMarkTheModeDecides(): void
    {
        $this->translator->importTranslations('json', 'm', self::json(['h' => 'Здравствуй']), 'ru', mode: ImportMode::Machine);
        $this->translator->importTranslations('json', 'm', self::json(['b' => 'До встречи']), 'ru');

        $this->assertTrue($this->machine('Hello'));
        $this->assertFalse($this->machine('Bye'));
    }

    private function group(string $pattern): Group
    {
        foreach ($this->store->groups as $group) {
            if ($group->originalPattern === $pattern) {
                return $group;
            }
        }

        self::fail('No group for ' . $pattern);
    }

    private function machine(string $pattern, string|int $key = 0): bool|null
    {
        return $this->translator->getTranslates($this->group($pattern)->id, 'ru')[$key]->machine;
    }
}
