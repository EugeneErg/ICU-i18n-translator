<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Exceptions\UnwritableMessagesException;
use EugeneErg\IcuI18nTranslator\FileLanguages;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\NoFormException;
use Tests\Support\PipeRefusingFormatter;

use function array_map;

/**
 * A translation the format cannot write is left out of the file, as if it were not translated yet; the rest of
 * the file is written and carried by UnwritableMessagesException.
 *
 * @internal
 */
final class UnwritableMessagesTest extends TestCase
{
    private const SOURCE = '{"source":"en","en":{"a":"Hello","b":"Bye"}}';

    /**
     * The provider writes "Пока | до встречи" for "Bye": "|" has no form in the format.
     */
    private static function memory(FileLanguages $languages, int|null $maxMessages = null): InMemoryTranslator
    {
        $memory = new InMemoryTranslator(
            ['json' => new PipeRefusingFormatter($languages, $maxMessages)],
            ['Hello' => 'Привет', 'Bye' => 'Пока | до встречи'],
        );
        $memory->translator->addFile('json', 'm', self::SOURCE, 'en');

        return $memory;
    }

    /**
     * @return list<string>
     */
    private static function keys(UnwritableMessagesException $exception): array
    {
        return array_map(static fn (UnwrittenMessage $message): string => $message->key() . ' ' . $message->locale, $exception->messages);
    }

    #[Test]
    public function theFileIsWrittenWithoutTheTranslationItsFormatCannotWrite(): void
    {
        try {
            self::memory(FileLanguages::One)->translator->getFile('json', 'm', 'ru');
            self::fail('the file is not whole');
        } catch (UnwritableMessagesException $exception) {
            $this->assertSame('{"source":"en","ru":{"a":"Привет"}}', $exception->content);
            $this->assertSame(['b ru'], self::keys($exception));
            $this->assertInstanceOf(NoFormException::class, $exception->messages[0]->reason);
            $this->assertSame('These translations are left out of the file: b (ru): "|" has no form: Пока | до встречи.', $exception->getMessage());
        }
    }

    #[Test]
    public function aFileOfSeveralLanguagesKeepsTheSourceAndTheOtherLanguages(): void
    {
        $memory = self::memory(FileLanguages::All);
        $memory->translator->importTranslations('json', 'm', '{"source":"en","de":{"a":"Hallo","b":"Tschüss"}}', 'en');

        try {
            $memory->translator->updateFile('json', 'm', '{"comment":"keep me"}', 'de', 'ru');
            self::fail('the file is not whole');
        } catch (UnwritableMessagesException $exception) {
            $this->assertSame(
                '{"comment":"keep me","source":"en","en":{"a":"Hello","b":"Bye"},"de":{"a":"Hallo","b":"Tschüss"},"ru":{"a":"Привет"}}',
                $exception->content,
            );
            $this->assertSame(['b ru'], self::keys($exception));
        }
    }

    #[Test]
    public function aFileOverItsTemplateToo(): void
    {
        $this->expectException(UnwritableMessagesException::class);
        $this->expectExceptionMessage('b (ru)');

        self::memory(FileLanguages::All)->translator->updateFileFromTemplate('json', 'm', '{}', self::SOURCE, 'ru');
    }

    #[Test]
    public function messagesInGroupsAreFoundByTheirPath(): void
    {
        $memory = new InMemoryTranslator(['json' => new PipeRefusingFormatter(new IcuJsonFormatter())], ['Hello' => 'Привет', 'Bye' => 'Пока | до встречи']);
        $memory->translator->addFile('json', 'm', '{"menu":{"exit":"Bye","enter":"Hello"},"title":"Bye"}', 'en');

        try {
            $memory->translator->getFile('json', 'm', 'ru');
            self::fail('the file is not whole');
        } catch (UnwritableMessagesException $exception) {
            $this->assertSame('{"menu":{"enter":"Привет"}}', $exception->content);
            $this->assertSame(['menu.exit ru', 'title ru'], self::keys($exception));
            $this->assertSame(['menu', 'exit'], $exception->messages[0]->path);
        }
    }

    #[Test]
    public function aFailureOfTheWholeFileIsThrownAsItWas(): void
    {
        $memory = new InMemoryTranslator(['json' => new PipeRefusingFormatter(FileLanguages::One, maxMessages: 1)], ['Hello' => 'Привет', 'Bye' => 'Пока']);
        $memory->translator->addFile('json', 'm', self::SOURCE, 'en');

        $this->expectException(NoFormException::class);
        $this->expectExceptionMessage('The format holds 1 messages at most.');

        $memory->translator->getFile('json', 'm', 'ru');
    }

    #[Test]
    public function theSourceItselfIsNeverLeftOut(): void
    {
        $memory = new InMemoryTranslator(['json' => new PipeRefusingFormatter(FileLanguages::One)], []);
        $memory->translator->addFile('json', 'm', '{"source":"en","en":{"a":"Hello | Hi"}}', 'en');

        $this->expectException(NoFormException::class);

        // a message of the source the format cannot write: nothing to leave out
        $memory->translator->getFile('json', 'm', 'en');
    }
}
