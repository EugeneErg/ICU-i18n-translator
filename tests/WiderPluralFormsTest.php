<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryGroupTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryPathRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryStore;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslateRepository;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\Translator;
use EugeneErg\ICUMessageFormatParser\Parser;
use MessageFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\MarkupJsonFormatter;
use Tests\Support\TranslatorFactory;

use function array_slice;
use function count;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * A text for the number 1 alone in a language whose `one` is 1, 21, 31….
 *
 * @internal
 */
final class WiderPluralFormsTest extends TestCase
{
    private const ITEMS = '{n, plural, one {One item} other {# items}}';

    private const DICTIONARY = [
        'One item' => 'Один товар',
        '21 items' => '21 товар',
        '2 items' => '2 товара',
        ' items' => ' товаров',
    ];

    private static function json(string $message): string
    {
        return (string) json_encode(['m' => $message], JSON_UNESCAPED_UNICODE);
    }

    #[Test]
    public function theFormIsTranslatedWithANumberOfItsOwn(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $translate = static fn (int $n): string => $factory->translator->translateMessage(self::ITEMS, ['n' => $n], 'ru', 'en');

        $this->assertSame(['1 товар', '21 товар', '22 товара', '5 товаров'], array_map($translate, [1, 21, 22, 5]));
        $this->assertSame(['21 items', '2 items', '5 items'], $factory->machine->requests);
    }

    /**
     * @param list<string> $requests
     */
    #[DataProvider('provideFilesCases')]
    #[Test]
    public function files(string $message, string $locale, string $expected, array $requests): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->addFile('json', 'messages', self::json($message), 'en');

        $this->assertSame(self::json($expected), $factory->translator->getFile('json', 'messages', $locale));
        $this->assertSame($requests, array_slice($factory->machine->requests, 0, count($requests)));
    }

    /**
     * @return iterable<string, array{string, string, string, list<string>}>
     */
    public static function provideFilesCases(): iterable
    {
        yield 'one has more numbers' => [
            self::ITEMS,
            'ru',
            '{n, plural, one {# товар} few {# товара} other {# товаров}}',
            ['21 items', '{0} items', '2 items'],
        ];

        yield 'the number 1 in both languages' => [
            self::ITEMS, 'de', '{n, plural, one {Один товар} other {# товаров}}', ['One item', '{0} items'],
        ];

        yield 'French one is 0 too' => [
            self::ITEMS, 'fr', '{n, number} товаров', ['0 items', '{0} items'],
        ];

        yield 'French 0 has a text of its own' => [
            '{n, plural, =0 {Empty} one {One item} other {# items}}',
            'fr',
            '{n, plural, =0 {Empty} one {Один товар} other {# товаров}}',
            ['Empty', 'One item', '{0} items'],
        ];

        yield 'an exact 1 stays' => [
            '{n, plural, =1 {One item} other {# items}}',
            'ru',
            '{n, plural, =1 {Один товар} one {# товар} few {# товара} other {# товаров}}',
            ['One item', '{0} items', '21 items', '2 items'],
        ];

        yield 'no variant shows the number: it stands beside the text' => [
            '{n, plural, one {item} other {items}}', 'ru', '{n, plural, one {item} other {items}}', ['item', 'items'],
        ];

        yield 'under a select, each by itself' => [
            '{g, select, f {{n, plural, one {She has One item} other {She has # items}}} other {{n, plural, one {He has # item} other {He has # items}}}}',
            'ru',
            '{g, select, f {She has {n, plural, one {# товар} few {# товара} other {# товаров}}} other {He has {n, plural, one {# item} few {# товара} other {# товаров}}}}',
            ['She has 21 items', 'She has {0} items', 'He has {0} item', 'He has {0} items'],
        ];

        yield 'an offset' => [
            '{n, plural, offset:1 =1 {you} one {you and One item} other {you and # items}}',
            'ru',
            'you{n, plural, offset:1 =1 {} one { and # товар} few { and # товара} other { and # товаров}}',
            ['you', 'you and 21 items'],
        ];
    }

    #[Test]
    public function aTranslationWithoutTheNumberIsNotTaken(): void
    {
        $factory = new TranslatorFactory(['21 items' => 'двадцать один товар'] + self::DICTIONARY);
        $factory->translator->addFile('json', 'messages', self::json(self::ITEMS), 'en');

        $this->assertSame(
            self::json('{n, plural, one {Один товар} few {# товара} other {# товаров}}'),
            $factory->translator->getFile('json', 'messages', 'ru'),
            'as written: right for 1 at least',
        );
    }

    /**
     * Every form of two plurals tells both numbers.
     */
    #[Test]
    public function twoPlurals(): void
    {
        $factory = new TranslatorFactory([]);
        $message = '{n, plural, one {One item} other {# items}} on {p, plural, one {one page} other {# pages}}';
        $factory->translator->addFile('json', 'messages', self::json($message), 'en');

        /** @var array{m: string} $file */
        $file = json_decode($factory->translator->getFile('json', 'messages', 'ru'), true, 512, JSON_THROW_ON_ERROR);

        foreach ([1, 2, 5, 21, 22] as $n) {
            foreach ([1, 3, 5, 31] as $p) {
                $this->assertSame("{$n} items on {$p} pages", MessageFormatter::formatMessage('ru', $file['m'], ['n' => $n, 'p' => $p]));
                $this->assertSame("{$n} items on {$p} pages", $factory->translator->translateMessage($message, ['n' => $n, 'p' => $p], 'ru', 'en'));
            }
        }
    }

    #[Test]
    public function theNumberOfOneSideOnly(): void
    {
        $factory = new TranslatorFactory([]);
        $message = '{n, plural, one {One item} other {# items}} on {p, plural, one {# page} other {# pages}}';

        $this->assertSame('21 items on 22 pages', $factory->translator->translateMessage($message, ['n' => 21, 'p' => 22], 'ru', 'en'));
    }

    #[Test]
    public function aVariantWithOtherMarkupIsTranslatedAsItIs(): void
    {
        $memory = new InMemoryTranslator(['html' => new MarkupJsonFormatter()], self::DICTIONARY);
        $message = '{n, plural, one {One item} other {<b>#</b> items}}';
        $memory->translator->addFile('html', 'messages', self::json($message), 'en');
        $file = $memory->translator->getFile('html', 'messages', 'ru');

        $this->assertStringContainsString('one {Один товар}', $file);
        $this->assertSame([], $memory->translator->importTranslations('html', 'messages', $file, 'ru')->skipped, 'the file can be read back');
    }

    #[Test]
    public function aModelThatWroteTheFormForOneNumberIsNotTakenForIt(): void
    {
        $model = new CallbackMessageTranslator(static fn (SourceMessage $message): string => '{n, plural, one {Этот товар} few {# товарика} many {# товариков} other {# товариков}}');
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$model]);
        $factory->translator->addFile('json', 'messages', self::json(self::ITEMS), 'en');

        $this->assertSame(
            self::json('{n, plural, one {# товар} few {# товарика} other {# товариков}}'),
            $factory->translator->getFile('json', 'messages', 'ru'),
            'the rest of its answer is',
        );
        $this->assertSame('21 items', $factory->machine->requests[0]);
    }

    #[Test]
    public function aModelThatShowsTheNumberIsTakenWhole(): void
    {
        $answer = '{n, plural, one {# товарик} few {# товарика} many {# товариков} other {# товара}}';
        $model = new CallbackMessageTranslator(static fn (SourceMessage $message): string => $answer);
        $factory = new TranslatorFactory(self::DICTIONARY, providers: [$model]);

        $this->assertSame('21 товарик', $factory->translator->translateMessage(self::ITEMS, ['n' => 21], 'ru', 'en'));
        $this->assertSame([], $factory->machine->requests);
    }

    #[Test]
    public function withoutAProviderOfTextsTheModelIsTaken(): void
    {
        $answer = '{n, plural, one {Этот товар} few {# товара} many {# товаров} other {# товара}}';
        $store = new InMemoryStore();
        $groups = new InMemoryGroupRepository($store);
        $translates = new InMemoryTranslateRepository($store);
        $paths = new InMemoryPathRepository($store);
        $model = new CallbackMessageTranslator(static fn (SourceMessage $message): string => $answer);
        $translator = new Translator($groups, $groups, $translates, $translates, new InMemoryGroupTranslateRepository($store), $paths, $paths, new Parser(), [$model], ['json' => new IcuJsonFormatter()]);
        $translator->addFile('json', 'messages', self::json(self::ITEMS), 'en');

        $this->assertStringContainsString('one {Этот товар}', $translator->getFile('json', 'messages', 'ru'));
    }

    #[Test]
    public function whatAPersonWroteStays(): void
    {
        $factory = new TranslatorFactory(self::DICTIONARY);
        $factory->translator->addFile('json', 'messages', self::json(self::ITEMS), 'en');
        $written = self::json('{n, plural, one {Всего один} few {# товара} other {# товаров}}');
        $factory->translator->importTranslations('json', 'messages', $written, 'ru');

        $this->assertSame($written, $factory->translator->getFile('json', 'messages', 'ru'));
    }

    #[Test]
    public function aMessageInAnUnknownLanguage(): void
    {
        $store = new InMemoryStore();
        $factory = new TranslatorFactory(self::DICTIONARY, $store);

        $this->assertSame('21 товар', $factory->translator->translateMessage(self::ITEMS, ['n' => 21], 'ru'));
        $this->assertSame(['One item', '21 items'], $factory->machine->requests);
    }
}
