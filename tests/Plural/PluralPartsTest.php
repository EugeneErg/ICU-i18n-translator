<?php

declare(strict_types=1);

namespace Tests\Plural;

use EugeneErg\IcuI18nTranslator\Plural\LocaleVariator;
use EugeneErg\IcuI18nTranslator\Plural\PluralRules;
use EugeneErg\IcuI18nTranslator\Plural\SlotKey;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\Plural;
use EugeneErg\ICUMessageFormatParser\DataTransferObjects\SelectOrdinal;
use EugeneErg\ICUMessageFormatParser\Parser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class PluralPartsTest extends TestCase
{
    #[Test]
    public function rulesFindEveryCategory(): void
    {
        $rules = new PluralRules();

        $this->assertSame(['one', 'other', 'many'], array_keys($rules->samples('fr')), 'French many starts at a million');
        $this->assertContains(1000000, $rules->samples('fr')['many']);
        $this->assertSame([0.1, 0.5, 1.5, 2.5, 10.5], $rules->samples('ru')['other']);
        $this->assertSame([1, 21, 31, 41, 51], $rules->samples('ru')['one']);
        $this->assertSame(['other', 'one', 'two', 'few'], array_keys($rules->samples('en', 'selectordinal')));
        $this->assertSame($rules->samples('ru'), $rules->samples('ru'));
    }

    #[Test]
    public function slotKeyParts(): void
    {
        $plural = Plural::create('count', ['other' => []]);

        $this->assertSame('plural:count=few', SlotKey::part($plural, 'few'));
        $this->assertSame('selectordinal:n=two', SlotKey::part(SelectOrdinal::create('n', ['other' => []]), 'two'));
        $this->assertSame('1', SlotKey::base('1@plural:count=few'));
        $this->assertSame('1', SlotKey::base('1'));
        $this->assertTrue(SlotKey::isDerived('1@plural:count=few'));
        $this->assertFalse(SlotKey::isDerived('1'));
        $this->assertSame(
            [['plural', 'count', 'few'], ['selectordinal', 'n', 'two']],
            SlotKey::parts('1@plural:count=few@selectordinal:n=two@broken'),
        );
    }

    #[Test]
    public function fallbacksDropFewestPartsFirst(): void
    {
        $this->assertSame(['1'], SlotKey::fallbacks('1'));
        $this->assertSame(['1@a', '1'], SlotKey::fallbacks('1@a'));
        $this->assertSame(['1@a@b', '1@a', '1@b', '1'], SlotKey::fallbacks('1@a@b'));
        $this->assertSame(
            ['1@a@b@c', '1@a@b', '1@a@c', '1@b@c', '1@a', '1@b', '1@c', '1'],
            SlotKey::fallbacks('1@a@b@c'),
        );
    }

    #[Test]
    public function variatorGetsMissingCategoriesOfTheLanguage(): void
    {
        $parser = new Parser();
        $variator = $parser->typesToCases($parser->parse('{count, plural, one {# post} other {# posts}}'))->variator;
        $localeVariator = new LocaleVariator();

        $this->assertSame(
            '{count, plural, one {0} few {1@plural:count=few} many {1@plural:count=many} other {1}}',
            (string) $localeVariator->forLocale($variator, 'ru'),
        );
        $this->assertSame('{count, plural, one {0} other {1}}', (string) $localeVariator->forLocale($variator, 'en'));
        $this->assertSame(['0', '1@plural:count=many', '1'], $localeVariator->keys($localeVariator->forLocale($variator, 'fr')));
    }

    #[Test]
    public function exactOptionsCoveringACategoryMakeItUnnecessary(): void
    {
        $parser = new Parser();
        $variator = $parser->typesToCases($parser->parse('{n, plural, =0 {none} =1 {one} =2 {two} other {# items}}'))->variator;

        // Arabic zero = {0}, one = {1}, two = {2}: all caught by =N
        $this->assertSame(
            '{n, plural, =0 {0} =1 {1} =2 {2} few {3@plural:n=few} many {3@plural:n=many} other {3}}',
            (string) (new LocaleVariator())->forLocale($variator, 'ar'),
        );
    }

    #[Test]
    public function exactOptionsAreComparedWithTheOffset(): void
    {
        $parser = new Parser();
        $variator = $parser->typesToCases($parser->parse('{n, plural, offset:1 =1 {just you} other {you and # others}}'))->variator;

        // `#` = n − 1, so Arabic `zero` (# = 0) is n = 1, caught by =1
        $this->assertStringNotContainsString('zero', (string) (new LocaleVariator())->forLocale($variator, 'ar'));
    }

    #[Test]
    public function nestedSelectorsAreAdaptedToo(): void
    {
        $parser = new Parser();
        $variator = $parser->typesToCases($parser->parse('{g, select, f {{n, plural, one {a} other {b}}} other {c}}'))->variator;

        $this->assertSame(
            '{g, select, f {{n, plural, one {0} few {1@plural:n=few} many {1@plural:n=many} other {1}}} other {2}}',
            (string) (new LocaleVariator())->forLocale($variator, 'ru'),
        );
    }
}
