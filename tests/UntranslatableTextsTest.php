<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\UnwrittenMessage;
use EugeneErg\IcuI18nTranslator\Exceptions\TranslationFailedException;
use EugeneErg\IcuI18nTranslator\Exceptions\UnwritableMessagesException;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\RefusingTranslator;

use function array_map;

/**
 * A text no provider translates costs neither the texts of its batch nor the file: it is left out, as if not
 * translated yet, and asked again the next time.
 *
 * @internal
 */
final class UntranslatableTextsTest extends TestCase
{
    private const DICTIONARY = ['Hello' => 'Привет', 'Bye' => 'Пока', 'Thanks' => 'Спасибо'];

    private const FILE = '{"greetings":{"hello":"Hello","bye":"Bye"},"thanks":"Thanks"}';

    /**
     * @param list<TranslatorInterface> $providers
     */
    private static function translator(array $providers): Translator
    {
        $store = new InMemoryStore();
        $groups = new InMemoryGroupRepository($store);
        $translates = new InMemoryTranslateRepository($store);
        $paths = new InMemoryPathRepository($store);

        return new Translator(
            readGroupRepository: $groups,
            writeGroupRepository: $groups,
            readTranslateRepository: $translates,
            writeTranslateRepository: $translates,
            writeGroupTranslateRepository: new InMemoryGroupTranslateRepository($store),
            readPathRepository: $paths,
            writePathRepository: $paths,
            parser: new Parser(),
            translators: $providers,
            formatters: ['json' => new IcuJsonFormatter()],
        );
    }

    /**
     * @return list<string>
     */
    private static function keys(UnwritableMessagesException $exception): array
    {
        return array_map(static fn (UnwrittenMessage $message): string => $message->key() . ' ' . $message->locale, $exception->messages);
    }

    #[Test]
    public function aTextNoProviderTranslatesIsLeftOutAndTheRestIsWritten(): void
    {
        $provider = new RefusingTranslator(self::DICTIONARY, ['Bye']);
        $translator = self::translator([$provider]);
        $translator->addFile('json', 'm', self::FILE, 'en');

        try {
            $translator->getFile('json', 'm', 'ru');
            self::fail('the file is not whole');
        } catch (UnwritableMessagesException $exception) {
            $this->assertSame('{"greetings":{"hello":"Привет"},"thanks":"Спасибо"}', $exception->content);
            $this->assertSame(['greetings.bye ru'], self::keys($exception));
            $this->assertInstanceOf(TranslationFailedException::class, $exception->messages[0]->reason);
            $this->assertSame(
                'These translations are left out of the file: greetings.bye (ru): All translation providers failed: Cannot translate "Bye"..',
                $exception->getMessage(),
            );
        }

        $this->assertSame([['Hello', 'Bye', 'Thanks']], $provider->requests, 'what it translated is kept, what it could not is not asked twice');

        // the next call asks for it again, and for nothing else
        $this->expectException(UnwritableMessagesException::class);

        try {
            $translator->getFile('json', 'm', 'ru');
        } finally {
            $this->assertSame([['Hello', 'Bye', 'Thanks'], ['Bye']], $provider->requests);
        }
    }

    #[Test]
    public function theNextProviderGetsOnlyWhatTheFirstCouldNotTranslate(): void
    {
        $first = new RefusingTranslator(self::DICTIONARY, ['Bye']);
        $second = new RefusingTranslator(['Bye' => 'До свидания']);
        $translator = self::translator([$first, $second]);
        $translator->addFile('json', 'm', self::FILE, 'en');

        $this->assertSame('{"greetings":{"hello":"Привет","bye":"До свидания"},"thanks":"Спасибо"}', $translator->getFile('json', 'm', 'ru'));
        $this->assertSame([['Bye']], $second->requests);
    }

    #[Test]
    public function aRequestEveryProviderFailsFailsTheFile(): void
    {
        // the providers are down or out of their quota: it is not the texts
        $provider = new RefusingTranslator(self::DICTIONARY, ['Bye'], partial: false);
        $translator = self::translator([$provider]);
        $translator->addFile('json', 'm', self::FILE, 'en');

        $this->expectException(TranslationFailedException::class);

        try {
            $translator->getFile('json', 'm', 'ru');
        } finally {
            $this->assertCount(1, $provider->requests);
        }
    }

    #[Test]
    public function severalTextsNoProviderTranslatesAreLeftOutToo(): void
    {
        $provider = new RefusingTranslator(self::DICTIONARY, ['Bye', 'Thanks']);
        $translator = self::translator([$provider]);
        $translator->addFile('json', 'm', self::FILE, 'en');

        // the second time nothing of the request is translated, but the provider answers: it is not down
        for ($call = 0; $call < 2; ++$call) {
            try {
                $translator->getFile('json', 'm', 'ru');
                self::fail('the file is not whole');
            } catch (UnwritableMessagesException $exception) {
                $this->assertSame('{"greetings":{"hello":"Привет"}}', $exception->content);
            }
        }

        $this->assertSame([['Hello', 'Bye', 'Thanks'], ['Bye', 'Thanks']], $provider->requests);
    }

    #[Test]
    public function aFormNoProviderTranslatesWithItsNumberIsTranslatedAsItIs(): void
    {
        $provider = new RefusingTranslator(['One item' => 'Один товар'], ['21 items']);
        $translator = self::translator([$provider]);

        $this->assertSame('Один товар', $translator->translateMessage('{n, plural, one {One item} other {# items}}', ['n' => 1], 'ru', 'en'));
        $this->assertSame([['21 items'], ['One item']], $provider->requests);
    }

    #[Test]
    public function aMessageOutsideAFileStillFails(): void
    {
        $translator = self::translator([new RefusingTranslator(self::DICTIONARY, ['Bye'])]);

        $this->expectException(TranslationFailedException::class);

        $translator->translateMessage('Bye', [], 'ru', 'en');
    }
}
