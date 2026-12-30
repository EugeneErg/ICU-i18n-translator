<?php

declare(strict_types=1);

namespace Tests\Plural;

use EugeneErg\IcuI18nTranslator\Plural\SampledVariant;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Pattern;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Text;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Types;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A variant of a plural form the message has not, written with a number of that form.
 *
 * @internal
 */
final class SampledVariantTest extends TestCase
{
    private Parser $parser;

    protected function setUp(): void
    {
        $this->parser = new Parser();
    }

    #[Test]
    public function aFormIsWrittenWithANumberOfIt(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# item} other {# items in your cart}}'), '1@plural:count=few', 'ru');

        $this->assertSame('2 items in your cart', (string) $sampled->types, 'few in Russian: 2, 3, 4, 22…');
        $this->assertSame('{count, number} товара в корзине', (string) $sampled->restore($this->text('2 товара в корзине')));
    }

    #[Test]
    public function theNumberMayMove(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# file was deleted} other {# files were deleted}}'), '1@plural:count=few', 'pl');

        $this->assertSame('Usunięto {count, number} pliki', (string) $sampled->restore($this->text('Usunięto 2 pliki')));
    }

    #[Test]
    public function aNumberTheTextHoldsIsNotChosen(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# item, 2 left} other {# items, 2 left}}'), '1@plural:count=few', 'ru');

        $this->assertSame('3 items, 2 left', (string) $sampled->types);
        $this->assertSame('{count, number} товара, осталось 2', (string) $sampled->restore($this->text('3 товара, осталось 2')));
    }

    #[Test]
    public function zeroAndOneAreChosenOnlyWhenTheFormHasNoOther(): void
    {
        $many = $this->sampled($this->other('{count, plural, one {# item} other {# items}}'), '1@plural:count=many', 'ru');
        $one = $this->sampled($this->other('{count, plural, other {# items}}', 0), '0@plural:count=one', 'ru');

        $this->assertSame('5 items', (string) $many->types, 'many in Russian: 0, 5, 6…');
        $this->assertSame('21 items', (string) $one->types, 'one in Russian: 1, 21, 31…');
    }

    #[Test]
    public function everyPlaceOfTheNumberComesBack(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# item} other {# items: {count} of them}}'), '1@plural:count=few', 'ru');

        $this->assertSame('2 items: 2 of them', (string) $sampled->types);
        $this->assertSame('{count, number} товара: {count, number} из них', (string) $sampled->restore($this->text('2 товара: 2 из них')));
        $this->assertNull($sampled->restore($this->text('2 товара')), 'one of the two is lost');
    }

    #[Test]
    public function aTranslationThatLostTheNumberIsNotTaken(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# item} other {# items}}'), '1@plural:count=few', 'ru');

        $this->assertNull($sampled->restore($this->text('два товара')), 'written as a word');
        $this->assertNull($sampled->restore($this->text('2,5 товара')), 'part of another number');
        $this->assertNull($sampled->restore($this->text('12 товаров')), 'part of another number');
    }

    #[Test]
    public function otherPiecesOfTheTranslationStay(): void
    {
        $sampled = $this->sampled($this->other('{count, plural, one {# item of {total}} other {# items of {total}}}'), '1@plural:count=few', 'ru');
        $translated = new Types([new Pattern('2 товара из '), ...$this->parser->parse('{total}')->types, new Text('!')]);

        $this->assertSame("{count, number} товара из {total}'!'", (string) $sampled->restore($translated));
    }

    #[Test]
    public function theNumberUnderAnOffset(): void
    {
        $variant = $this->other('{n, plural, offset:1 =0 {nobody} one {you and # other} other {you and # others}}', 2);
        $sampled = $this->sampled($variant, '2@plural:n offset:1=few', 'ru');

        $this->assertSame('you and 2 others', (string) $sampled->types, '# shows n − 1');
        $this->assertSame('вы и {n, plural, offset:1 other {#}} других', (string) $sampled->restore($this->text('вы и 2 других')));
    }

    #[Test]
    public function severalPluralsGetANumberEach(): void
    {
        $variant = $this->parser->parse('{a, number} files in {b, number} folders');
        $sampled = $this->sampled($variant, '3@plural:a=few@plural:b=many', 'ru');

        $this->assertSame('2 files in 5 folders', (string) $sampled->types);
        $this->assertSame('{a, number} файла в {b, number} папках', (string) $sampled->restore($this->text('2 файла в 5 папках')));
    }

    #[Test]
    public function anOrdinalFormGetsAnOrdinalNumber(): void
    {
        $sampled = $this->sampled($this->parser->parse('{n, number}th place'), '1@selectordinal:n=one', 'en');

        $this->assertSame('21th place', (string) $sampled->types, 'English ordinal one: 1, 21, 31…');
    }

    #[Test]
    public function aVariantThatCannotBeWrittenWithANumber(): void
    {
        $words = $this->other('{count, plural, one {an item} other {some items}}');
        $percent = $this->parser->parse('{count, number, percent} done');

        $this->assertNull(SampledVariant::of($words, '1@plural:count=few', 'ru'), 'the number is not shown');
        $this->assertNull(SampledVariant::of($percent, '1@plural:count=few', 'ru'), 'shown as a percent, not as the number');
        $this->assertNull(SampledVariant::of($words, '1', 'ru'), 'not a derived slot');
        $this->assertNull(SampledVariant::of($this->parser->parse('{count, number}'), '1@plural:count=other', 'ru'), 'Russian other holds fractions only');
    }

    private function sampled(Types $variant, string $slot, string $locale): SampledVariant
    {
        $sampled = SampledVariant::of($variant, $slot, $locale);
        $this->assertNotNull($sampled);

        return $sampled;
    }

    private function other(string $message, int $key = 1): Types
    {
        return $this->parser->typesToCases($this->parser->parse($message))->types[$key];
    }

    private function text(string $text): Types
    {
        return new Types([new Pattern($text)]);
    }
}
