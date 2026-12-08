<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Support;

use NiekNijland\Lidl\Support\Text;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextTest extends TestCase
{
    /**
     * @return iterable<string, array{0: mixed, 1: int|null}>
     */
    public static function centsCases(): iterable
    {
        yield 'float' => [1.99, 199];
        yield 'float with a representation error' => [1.29, 129];
        yield 'integer' => [5, 500];
        yield 'zero' => [0, 0];
        yield 'numeric string' => ['19.99', 1999];
        yield 'integer string' => ['7', 700];
        yield 'half rounds away from zero' => [0.125, 13];
        yield 'many decimals' => [2.994, 299];
        yield 'negative' => [-1.0, null];
        yield 'negative string' => ['-1.50', null];
        yield 'null' => [null, null];
        yield 'text' => ['cheap', null];
        yield 'string with a comma' => ['1,99', null];
        yield 'exponent string' => ['1e2', null];
        yield 'empty string' => ['', null];
        yield 'nan' => [NAN, null];
        yield 'infinity' => [INF, null];
        yield 'absurdly large' => [1e15, null];
        yield 'boolean' => [true, null];
        yield 'list' => [[1.5], null];
    }

    #[DataProvider('centsCases')]
    public function test_cents(mixed $value, ?int $expected): void
    {
        $this->assertSame($expected, Text::cents($value));
    }

    public function test_absolute_url(): void
    {
        $this->assertSame('https://www.lidl.nl/p/a/p123456', Text::absoluteUrl('/p/a/p123456'));
        $this->assertSame('https://www.lidl.nl/', Text::absoluteUrl('/'));
        $this->assertSame('https://example.test/x.png', Text::absoluteUrl('https://example.test/x.png'));
        $this->assertNull(Text::absoluteUrl('http://example.test/x.png'));
        $this->assertNull(Text::absoluteUrl('p/a/p123456'));
        $this->assertNull(Text::absoluteUrl(''));
        $this->assertNull(Text::absoluteUrl(null));
        $this->assertNull(Text::absoluteUrl(12));
    }

    /**
     * @return iterable<string, array{0: string|null, 1: string|null}>
     */
    public static function cleanCases(): iterable
    {
        yield 'null' => [null, null];
        yield 'empty' => ['', null];
        yield 'only tags' => ['<p></p><br/>', null];
        yield 'only whitespace' => ["  \n\t ", null];
        yield 'plain text' => ['Hello', 'Hello'];
        yield 'tags become spaces' => ['<p><strong>Kunstkerstboom</strong> 180 cm</p><ul><li>a</li><li>b</li></ul>', 'Kunstkerstboom 180 cm a b'];
        yield 'tags with attributes' => ['a<a href="x>y">b</a>', 'a y">b'];
        yield 'xml entities' => ['&lt;b&gt; &amp; &quot;q&quot; &#39;s&#39; &apos;t&apos;', '<b> & "q" \'s\' \'t\''];
        yield 'numeric entities' => ['&#8364;5 &#x20AC;6', '€5 €6'];
        yield 'named entities' => ['a&nbsp;b &ndash; c &mdash; d &hellip; &euro; &reg; &trade;', "a b \u{2013} c \u{2014} d \u{2026} \u{20AC} \u{00AE} \u{2122}"];
        yield 'decoded tags are not stripped' => ['&lt;p&gt;x&lt;/p&gt;', '<p>x</p>'];
        yield 'whitespace runs collapse' => ["a \n\t b\u{00A0}\u{00A0}c\u{2003}d\u{3000}e", 'a b c d e'];
        yield 'trims' => ['  <b> x </b>  ', 'x'];
        yield 'unknown entity stays' => ['a &notanentity; b', 'a &notanentity; b'];
        yield 'invalid utf8 is scrubbed' => ["a\xFFb", 'a?b'];
    }

    #[DataProvider('cleanCases')]
    public function test_clean(?string $html, ?string $expected): void
    {
        $this->assertSame($expected, Text::clean($html));
    }

    public function test_percent(): void
    {
        $this->assertSame(35, Text::percent('-35%'));
        $this->assertSame(5, Text::percent('5 %'));
        $this->assertSame(100, Text::percent('100%'));
        $this->assertSame(24, Text::percent('Lidl Plus -24% -23%'));
        $this->assertSame(234, Text::percent('1234%'));
        $this->assertNull(Text::percent('met Lidl Plus'));
        $this->assertNull(Text::percent('35'));
        $this->assertNull(Text::percent(''));
        $this->assertNull(Text::percent(null));
    }

    public function test_coordinate_formatting(): void
    {
        $this->assertSame('52.3676', Text::coordinate(52.3676));
        $this->assertSame('4.9041', Text::coordinate(4.9041));
        $this->assertSame('5', Text::coordinate(5.0));
        $this->assertSame('52.123457', Text::coordinate(52.123456789));
        $this->assertSame('-3.5', Text::coordinate(-3.5));
        $this->assertSame('0', Text::coordinate(0.0));
        $this->assertSame('0', Text::coordinate(-0.0000001));
        $this->assertSame('100', Text::coordinate(100.0));
        $this->assertSame('0.000001', Text::coordinate(0.000001));
    }
}
