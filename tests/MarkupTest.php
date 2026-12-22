<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\DataTransferObjects\ImportResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceMessage;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\MessageTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\CallbackMessageTranslator;
use Tests\Support\CallbackTranslator;
use Tests\Support\IcuJsonFormatter;
use Tests\Support\MarkupJsonFormatter;

use function array_map;
use function array_reverse;
use function is_string;
use function json_decode;
use function json_encode;

use const JSON_UNESCAPED_UNICODE;

/**
 * Messages of formats whose text is XML: providers never see the markup, and a
 * translation that does not keep it is not stored.
 *
 * @internal
 */
final class MarkupTest extends TestCase
{
    private const DICTIONARY = [
        'Click ' => 'Нажмите ',
        'here' => 'здесь',
        ' & go' => ' и вперёд',
        'Press ' => 'Нажмите ',
        ' now' => ' сейчас',
        'Open' => 'Открыть',
        ' files' => ' файлов',
        ' file' => ' файл',
        'bold' => 'жирный',
        'Hi' => 'Привет',
    ];

    /**
     * @param array<string, string> $data
     */
    private static function json(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param array<string, string> $messages
     * @param array<MessageTranslatorInterface|TranslatorInterface> $providers
     */
    private static function translator(array $messages, array $providers = []): InMemoryTranslator
    {
        $memory = new InMemoryTranslator(
            ['xml' => new MarkupJsonFormatter(), 'json' => new IcuJsonFormatter()],
            self::DICTIONARY,
            $providers,
        );
        $memory->translator->addFile('xml', 'm', self::json($messages), 'en');

        return $memory;
    }

    #[Test]
    public function providersSeeOnlyTheWords(): void
    {
        $memory = self::translator(['a' => 'Click <g id="1">here</g> &amp; go']);

        $this->assertSame(
            self::json(['a' => 'Нажмите <g id="1">здесь</g> и вперёд']),
            $memory->translator->getFile('xml', 'm', 'ru'),
        );
        $this->assertSame(['Click {0}here{1} & go'], $memory->machine->requests, 'tags are placeholders, entities are characters');
    }

    #[Test]
    public function aCodeIsOnePlaceholderWithItsContent(): void
    {
        $memory = self::translator(['a' => 'Press <ph id="1">&lt;b&gt;</ph> now <x id="2"/><!-- c -->&nbsp;']);

        $this->assertSame(
            self::json(['a' => 'Нажмите <ph id="1">&lt;b&gt;</ph> сейчас <x id="2"/><!-- c -->&nbsp;']),
            $memory->translator->getFile('xml', 'm', 'ru'),
        );
        $this->assertSame(['Press {0} now {1}{2}{3}'], $memory->machine->requests);
    }

    #[Test]
    public function aCodeWithSignsOfIcuStaysText(): void
    {
        // the braces of the source are quoted; they come back as text, however ICU quotes them, not as an argument
        $memory = self::translator(['a' => "Press <ph>'{0}'</ph> now", 'b' => "Press <ph>'{'</ph> now"]);
        $file = json_decode($memory->translator->getFile('xml', 'm', 'ru'), true);
        $this->assertIsArray($file);
        $parser = new Parser();
        $text = static function (mixed $message) use ($parser): string {
            $words = '';

            foreach ($parser->parse(is_string($message) ? $message : '')->types as $type) {
                self::assertTrue($type instanceof Pattern || $type instanceof Text, 'a text, not an argument');
                $words .= $type->value;
            }

            return $words;
        };

        $this->assertSame('Нажмите <ph>{0}</ph> сейчас', $text($file['a'] ?? null));
        $this->assertSame('Нажмите <ph>{</ph> сейчас', $text($file['b'] ?? null));
    }

    #[Test]
    public function cdataIsWords(): void
    {
        $memory = self::translator(['a' => '<![CDATA[Click <b>here</b> & go]]>']);

        $this->assertSame(self::json(['a' => 'Нажмите &lt;b&gt;здесь&lt;/b&gt; и вперёд']), $memory->translator->getFile('xml', 'm', 'ru'));
        $this->assertSame(['Click <b>here</b> & go'], $memory->machine->requests, 'the tags in CDATA are text');
    }

    #[Test]
    public function anArgumentMayStandInsideATag(): void
    {
        $memory = self::translator(['a' => '<a href="{url}">Open</a> {count, number}']);

        $this->assertSame(
            self::json(['a' => '<a href="{url}">Открыть</a> {count, number}']),
            $memory->translator->getFile('xml', 'm', 'ru'),
        );
        $this->assertSame(['{0}Open{1} {2}'], $memory->machine->requests);
    }

    #[Test]
    public function everyVariantOfAPluralKeepsItsMarkup(): void
    {
        $memory = self::translator(['a' => '{n, plural, one {<b>#</b> file} other {<b>#</b> files}}']);

        $this->assertSame(
            self::json(['a' => '{n, plural, one {<b>#</b> файл} few {<b>#</b> файлов} many {<b>#</b> файлов} other {<b>#</b> файлов}}']),
            $memory->translator->getFile('xml', 'm', 'ru'),
        );
    }

    #[Test]
    public function wordsWithXmlCharactersAreEscaped(): void
    {
        $memory = self::translator(['a' => '<b>Hi</b>'], [new CallbackTranslator(static fn (array $pattern): array => array_map(static fn (string|Variable $item): string|Variable => $item === 'Hi' ? 'a < b & c > d' : $item, $pattern))]);

        $this->assertSame(self::json(['a' => '<b>a &lt; b &amp; c &gt; d</b>']), $memory->translator->getFile('xml', 'm', 'ru'));
    }

    #[Test]
    public function brokenNestingGoesToTheNextProvider(): void
    {
        // the end tags swap places: <b>bold<i>Hi</b></i>
        $swap = new CallbackTranslator(static fn (array $pattern): array => [$pattern[0], $pattern[1], $pattern[2], $pattern[3], $pattern[5], $pattern[4]]);
        $memory = self::translator(['a' => '<b>bold<i>Hi</i></b>'], [$swap]);

        $this->assertSame(self::json(['a' => '<b>жирный<i>Привет</i></b>']), $memory->translator->getFile('xml', 'm', 'ru'));
        $this->assertSame(1, $swap->calls);
        $this->assertSame(['{0}bold{1}Hi{2}{3}'], $memory->machine->requests);
    }

    #[Test]
    public function elementsMayChangeTheirOrder(): void
    {
        $reverse = new CallbackTranslator(static fn (array $pattern): array => array_reverse($pattern));
        $memory = self::translator(['a' => '<x id="1"/>Hi<x id="2"/>'], [$reverse]);

        $this->assertSame(self::json(['a' => '<x id="2"/>Hi<x id="1"/>']), $memory->translator->getFile('xml', 'm', 'ru'));
    }

    #[Test]
    public function aRepeatedOrLostCodeGoesToTheNextProvider(): void
    {
        $repeat = new CallbackTranslator(static fn (array $pattern): array => [...$pattern, $pattern[0]]);
        $lose = new CallbackTranslator(static fn (array $pattern): array => [$pattern[1]]);
        $memory = self::translator(['a' => '<x id="1"/>Hi'], [$repeat, $lose]);

        $this->assertSame(self::json(['a' => '<x id="1"/>Привет']), $memory->translator->getFile('xml', 'm', 'ru'));
        $this->assertSame(1, $repeat->calls);
        $this->assertSame(1, $lose->calls);
    }

    #[Test]
    public function aWholeMessageIsStoredOnlyWithTheSameMarkup(): void
    {
        $answers = [
            '<b>Hi</b>' => '<b>Привет</b>',
            '<b>Hi</b>!' => 'Привет <b>мир!',            // not closed
            '<b>Hi</b>?' => '<i>Привет</i>?',             // another element
            '<b>Hi</b>.' => 'Привет & пока.',             // a bare &
            '<b>Hi</b>,' => '<b title="x">Привет</b>,',   // the attributes changed
        ];
        $messages = new CallbackMessageTranslator(static fn (SourceMessage $message): string => $answers[$message->message]);
        $memory = self::translator(['a' => '<b>Hi</b>', 'b' => '<b>Hi</b>!', 'c' => '<b>Hi</b>?', 'd' => '<b>Hi</b>.', 'e' => '<b>Hi</b>,'], [$messages]);

        $this->assertSame(
            self::json(['a' => '<b>Привет</b>', 'b' => '<b>Привет</b>!', 'c' => '<b>Привет</b>?', 'd' => '<b>Привет</b>.', 'e' => '<b>Привет</b>,']),
            $memory->translator->getFile('xml', 'm', 'ru'),
        );
        $this->assertCount(4, $memory->machine->requests, 'all but the first went the variant way');
    }

    #[Test]
    public function anImportKeepsTheMarkupOrIsSkipped(): void
    {
        $memory = self::translator(['a' => 'Click <g id="1">here</g>', 'b' => '<x id="1"/>Hi<x id="2"/>', 'c' => '<b>Hi</b>']);

        $result = $memory->translator->importTranslations('xml', 'm', self::json([
            'a' => 'Нажмите <g id="2">здесь</g>',
            'b' => '<x id="2"/>Привет<x id="1"/>',
            'c' => '<b>Привет</i>',
        ]), 'ru');

        $this->assertSame(['b'], $result->imported);
        $this->assertSame(
            [
                'a' => 'the markup of the translation differs from the message: expected [</g>, <g id="1">], got [</g>, <g id="2">]',
                'c' => 'the translation is not well-formed markup: The end tag </i> does not close the open element.',
            ],
            $result->skipped,
        );
        $this->assertSame([], $memory->machine->requests);
    }

    #[Test]
    public function aMalformedMessageOfAFileIsSkipped(): void
    {
        $memory = new InMemoryTranslator(['xml' => new MarkupJsonFormatter()], self::DICTIONARY);

        $result = $memory->translator->addFile('xml', 'm', self::json(['a' => 'Hi & bye', 'b' => '<b>Hi</b>']), 'en');

        $this->assertEquals(
            new ImportResult(['b'], ['a' => 'the message is not well-formed markup: A bare "&" at byte 3: write it as &amp;.']),
            $result,
        );
        $this->assertSame(self::json(['b' => '<b>Hi</b>']), $memory->translator->getFile('xml', 'm', 'en'));
    }

    #[Test]
    public function aMessageThatBecameMalformedKeepsWhatIsStored(): void
    {
        $memory = new InMemoryTranslator(['xml' => new MarkupJsonFormatter()], self::DICTIONARY);
        $memory->translator->addFile('xml', 'm', self::json(['a' => 'Hi', 'b' => '<b>Hi</b>']), 'en');

        $memory->translator->addFile('xml', 'm', self::json(['a' => 'Hi & bye', 'b' => 'Bye']), 'en');

        $this->assertSame(self::json(['a' => 'Hi', 'b' => 'Bye']), $memory->translator->getFile('xml', 'm', 'en'));
    }

    #[Test]
    public function aFormatWithoutMarkupSendsTagsAsText(): void
    {
        $memory = new InMemoryTranslator(['json' => new IcuJsonFormatter()], self::DICTIONARY);
        $memory->translator->addFile('json', 'm', self::json(['a' => 'a < b & <b>c</b>']), 'en');
        $memory->translator->getFile('json', 'm', 'ru');

        $this->assertSame(['a < b & <b>c</b>'], $memory->machine->requests);
    }
}
