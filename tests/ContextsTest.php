<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\Entities\Group;
use EugeneErg\IcuI18nTranslator\ImportMode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\TranslatorFactory;

/**
 * Contexts given to messages by their keys, for formats that cannot hold them.
 *
 * @internal
 */
final class ContextsTest extends TestCase
{
    private const FILE = '{"menu":{"open":"Open"},"status":{"open":"Open","closed":{"early":"Closed"}},"open":"Open"}';

    /**
     * @return list<array{string, string|null}> the stored messages with their contexts
     */
    private static function contexts(TranslatorFactory $factory): array
    {
        return array_values(array_map(
            static fn (Group $group): array => [$group->originalPattern, $group->context],
            $factory->store->groups,
        ));
    }

    #[Test]
    public function theFirstPatternThatFitsAKeyGivesItsContext(): void
    {
        $factory = new TranslatorFactory([]);

        $result = $factory->translator->addFile('json', 'm', self::FILE, 'en', contexts: [
            'status.open' => 'state of an order',
            'status.*' => 'order',
            '*.open' => 'command',
        ]);

        $this->assertSame([], $result->unusedContexts);
        $this->assertSame([
            ['Open', 'command'],
            ['Open', 'state of an order'],
            ['Closed', 'order'],
            ['Open', null],
        ], self::contexts($factory));
    }

    #[Test]
    public function itIsCombinedWithThatOfTheFile(): void
    {
        $factory = new TranslatorFactory([]);

        $factory->translator->addFile('json', 'm', '{"open":"Open"}', 'en', 'shop', ['open' => 'command']);

        $this->assertSame([['Open', 'shop / command']], self::contexts($factory));
    }

    #[Test]
    public function patternsNoMessageHasAreReported(): void
    {
        $result = (new TranslatorFactory([]))->translator->addFile('json', 'm', '{"1":"Open","a.b":"Closed"}', 'en', contexts: [
            '1' => 'a number is a key too',
            'staus.*' => 'a typo',
            'a?b' => 'only * is special',
        ]);

        $this->assertSame(['staus.*', 'a?b'], $result->unusedContexts);
        $this->assertSame(['staus.*', 'a?b', 'c'], $result->merge(new ImportResult(unusedContexts: ['c']))->unusedContexts);
    }

    #[Test]
    public function aNewContextIsTranslatedThoughTheFileHoldsTheOldText(): void
    {
        $factory = new TranslatorFactory(['Open' => 'Открыть']);
        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en');
        $old = $factory->translator->getFile('json', 'm', 'ru');

        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en', contexts: ['status' => 'state of an order']);
        $result = $factory->translator->importTranslations('json', 'm', $old, 'ru', mode: ImportMode::Changes);
        $this->assertSame([], $result->imported);
        $this->assertSame(['status' => 'a machine made it for another context, it will be translated for this one'], $result->skipped);

        $factory->translator->getFile('json', 'm', 'ru');
        $this->assertSame(['Open', 'Open'], $factory->machine->requests, 'asked again for the context');

        // translated for the context, the same text is its own
        $result = $factory->translator->importTranslations('json', 'm', $old, 'ru', mode: ImportMode::Changes);
        $this->assertSame(['status'], $result->imported);
    }

    #[Test]
    public function aPersonsTextIsKeptInANewContext(): void
    {
        $factory = new TranslatorFactory(['Open' => 'Открыть']);
        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en');
        $factory->translator->getFile('json', 'm', 'ru');

        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en', contexts: ['status' => 'state of an order']);
        $factory->translator->importTranslations('json', 'm', '{"status":"Открыт"}', 'ru', mode: ImportMode::Changes);

        $this->assertStringContainsString('Открыт"', $factory->translator->getFile('json', 'm', 'ru'));
        $this->assertSame(['Open'], $factory->machine->requests);
    }

    #[Test]
    public function aTextGivenByAPersonIsTakenWhateverMadeItElsewhere(): void
    {
        $factory = new TranslatorFactory(['Open' => 'Открыть']);
        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en');
        $old = $factory->translator->getFile('json', 'm', 'ru');
        $factory->translator->addFile('json', 'm', '{"status":"Open"}', 'en', contexts: ['status' => 'state of an order']);

        $this->assertSame(['status'], $factory->translator->importTranslations('json', 'm', $old, 'ru')->imported);
    }
}
