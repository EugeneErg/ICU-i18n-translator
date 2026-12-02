<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\MarkupJsonFormatter;

use function json_encode;

use const JSON_UNESCAPED_UNICODE;

/**
 * What of a text with markup is words, what is markup, and what is not XML at all.
 *
 * @internal
 */
final class MarkupSyntaxTest extends TestCase
{
    /**
     * @return list<string> the texts the provider was asked to translate
     */
    private static function requests(string $message): array
    {
        $memory = new InMemoryTranslator(['xml' => new MarkupJsonFormatter()]);
        $memory->translator->addFile('xml', 'm', (string) json_encode(['a' => $message], JSON_UNESCAPED_UNICODE), 'en');
        $memory->translator->getFile('xml', 'm', 'ru');

        return $memory->machine->requests;
    }

    #[Test]
    public function wordsElementsAndCodes(): void
    {
        $this->assertSame(
            ["Tom & Jerry {0}<{1}{2}{3}{4}{5}{6}\t"],
            self::requests("Tom &amp; &#74;&#x65;rry <b class=\"x\" id=\"1\" >&lt;<br/></b >&nbsp;<!-- <b> --><?pi x?><![CDATA[<]]>\t"),
        );
    }

    #[Test]
    public function aCodeElementIsOnePieceWithItsContent(): void
    {
        $this->assertSame(['a {0}{1} b'], self::requests('a <ph id="1"><ph>&lt;b&gt;</ph><i>x</i></ph><ph/> b'));
    }

    #[Test]
    #[DataProvider('provideMalformedCases')]
    public function malformed(string $message, string $reason): void
    {
        $memory = new InMemoryTranslator(['xml' => new MarkupJsonFormatter()]);

        $result = $memory->translator->addFile('xml', 'm', (string) json_encode(['a' => $message], JSON_UNESCAPED_UNICODE), 'en');

        $this->assertSame(['a' => 'the message is not well-formed markup: ' . $reason], $result->skipped);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideMalformedCases(): iterable
    {
        yield 'a bare ampersand' => ['a & b', 'A bare "&" at byte 2: write it as &amp;.'];

        yield 'an ampersand without a semicolon' => ['a &amp b', 'A bare "&" at byte 2: write it as &amp;.'];

        yield 'a bare less-than' => ['a < b', 'A bare "<" at byte 2: write it as &lt;.'];

        yield 'an attribute without quotes' => ['<a href=x>', 'A bare "<" at byte 0: write it as &lt;.'];

        yield 'an element not closed' => ['<b>a<i>b</i>', 'The element <b> is not closed.'];

        yield 'an end tag out of order' => ['<b><i>a</b></i>', 'The end tag </b> does not close the open element.'];

        yield 'an end tag of nothing' => ['a</b>', 'The end tag </b> does not close the open element.'];

        yield 'a comment not closed' => ['a <!-- b', '<!-- at byte 2 is not closed with -->.'];

        yield 'CDATA not closed' => ['<![CDATA[a', '<![CDATA[ at byte 0 is not closed with ]]>.'];

        yield 'a reference to NUL' => ['&#0;', 'The character reference &#0; is not a character of XML.'];

        yield 'a surrogate' => ['&#xD800;', 'The character reference &#xD800; is not a character of XML.'];

        yield 'NUL itself' => ["a\0", 'XML text cannot contain the NUL character.'];

        yield 'markup cut by a selector' => ['<b>{n, plural, one {#</b> file} other {#</b> files}}', 'The end tag </b> does not close the open element.'];
    }
}
