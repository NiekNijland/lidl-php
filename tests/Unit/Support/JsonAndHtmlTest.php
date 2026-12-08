<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Support;

use JsonException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Support\CanonicalJson;
use NiekNijland\Lidl\Support\Html;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\TestCase;
use stdClass;

final class JsonAndHtmlTest extends TestCase
{
    use LidlAssertions;

    public function test_decode_keeps_empty_objects_and_numeric_looking_keys_as_objects(): void
    {
        $this->assertInstanceOf(stdClass::class, Json::decode('{}'));
        $this->assertSame([], Json::decode('[]'));
        $this->assertInstanceOf(stdClass::class, Json::decode('{"0":"a","1":"b"}'));
        $this->assertSame(['a' => ['b' => 1]], Json::decode('{"a":{"b":1}}'));
        $this->assertSame([['a' => 1], 2], Json::decode('[{"a":1},2]'));
        $this->assertSame('{}', trim(CanonicalJson::encode(Json::decode('{}'))));
    }

    public function test_decode_throws_on_invalid_json(): void
    {
        $this->expectException(JsonException::class);

        Json::decode('{nope');
    }

    public function test_typed_accessors(): void
    {
        $this->assertSame(['a' => 1], Json::object(['a' => 1]));
        $this->assertSame([], Json::object([]));
        $this->assertSame([], Json::object(new stdClass));
        $this->assertSame(['x' => 1], Json::members(['x' => 1]));
        $this->assertSame([['a' => 1]], Json::objects([['a' => 1]]));
        $this->assertSame([], Json::objects([]));
        $this->assertSame('x', Json::string('x'));
        $this->assertSame(3, Json::integer(3));
        $this->assertTrue(Json::boolean(true));

        foreach ([
            static fn (): array => Json::object([1, 2]),
            static fn (): array => Json::object('x'),
            static fn (): array => Json::object(null),
            static fn (): array => Json::objects(['a' => ['b' => 1]]),
            static fn (): array => Json::objects([1]),
            static fn (): array => Json::objects('x'),
            static fn (): string => Json::string(1),
            static fn (): int => Json::integer('1'),
            static fn (): int => Json::integer(-1),
            static fn (): int => Json::integer(1.0),
            static fn (): bool => Json::boolean(1),
        ] as $callback) {
            $this->assertLidlError(Reason::InvalidResponse, $callback);
        }
    }

    public function test_optional_accessors_turn_wrong_types_into_null(): void
    {
        $this->assertSame('a', Json::optionalString('a'));
        $this->assertNull(Json::optionalString(1));
        $this->assertSame(5, Json::optionalInteger(5));
        $this->assertSame(5, Json::optionalInteger('5'));
        $this->assertSame(-5, Json::optionalInteger('-5'));
        $this->assertSame(5, Json::optionalInteger(5.0));
        $this->assertNull(Json::optionalInteger(5.5));
        $this->assertNull(Json::optionalInteger('5.5'));
        $this->assertNull(Json::optionalInteger('x'));
        $this->assertNull(Json::optionalInteger(NAN));
        $this->assertNull(Json::optionalInteger(1e20));
        $this->assertNull(Json::optionalInteger(null));
        $this->assertSame(3.9, Json::optionalNumber(3.9));
        $this->assertSame(4, Json::optionalNumber(4));
        $this->assertNull(Json::optionalNumber('4'));
        $this->assertNull(Json::optionalNumber(INF));
        $this->assertTrue(Json::optionalBoolean(true));
        $this->assertNull(Json::optionalBoolean('true'));
        $this->assertSame([], Json::optionalObjects(null));
        $this->assertSame([['a' => 1]], Json::optionalObjects([['a' => 1]]));
        $this->assertLidlError(Reason::InvalidResponse, static fn (): array => Json::optionalObjects('x'));
    }

    public function test_number_literals_keep_their_upstream_form(): void
    {
        $json = CanonicalJson::encode(Json::decode('{"a":100.0,"b":3.9,"c":7,"d":52.35791}'));

        $this->assertStringContainsString('"a": 100.0', $json);
        $this->assertStringContainsString('"b": 3.9', $json);
        $this->assertStringContainsString('"c": 7,', $json);
        $this->assertStringContainsString('"d": 52.35791', $json);
    }

    public function test_canonical_json_is_unescaped_two_space_indented_and_newline_terminated(): void
    {
        $this->assertSame("{\n  \"url\": \"https://x/a\",\n  \"s\": \"crème \u{2028}\",\n  \"l\": [\n    1\n  ],\n  \"e\": []\n}\n", CanonicalJson::encode(['url' => 'https://x/a', 's' => "crème \u{2028}", 'l' => [1], 'e' => []]));
        $this->assertSame("{\n  \"t\": \"line\\n        indented\"\n}\n", CanonicalJson::encode(['t' => "line\n        indented"]));
    }

    public function test_all_fixtures_that_are_json_round_trip_byte_for_byte_after_canonicalisation(): void
    {
        foreach (['flyer-hah-wk50-2026.json', 'stores-nearby.json', 'store-single-NL00135.json', 'pdok-postcode-1012JS.json'] as $name) {
            $decoded = Json::decode(GoldenCases::fixture($name));

            $this->assertSame($decoded, Json::decode(CanonicalJson::encode($decoded)), $name);
        }
    }

    public function test_json_ld_returns_objects_in_document_order_and_skips_junk(): void
    {
        $html = '<script type="application/ld+json">{"@type":"A"}</script>'
            .'<script type="application/ld+json">not json</script>'
            .'<script type="application/ld+json">[1,2]</script>'
            .'<script type="application/ld+json">"text"</script>'
            .'<script type="text/javascript">{"@type":"X"}</script>'
            ."<script data-x='1' type='application/ld+json'>{\"@type\":\"B\"}</script>"
            .'<SCRIPT TYPE="application/ld+json">{"@type":"C"}</SCRIPT>';

        $types = array_map(static fn (array $object): mixed => $object['@type'], Html::jsonLd($html));

        $this->assertSame(['A', 'B', 'C'], $types);
        $this->assertSame(['@type' => 'B'], Html::firstJsonLdOfType($html, 'B'));
        $this->assertNull(Html::firstJsonLdOfType($html, 'X'));
        $this->assertSame([], Html::jsonLd('<html></html>'));
    }

    public function test_grid_data_is_entity_decoded_in_document_order(): void
    {
        $html = '<div data-grid-data="{&quot;a&quot;:&quot;x &amp; y&quot;,&quot;b&quot;:&#39;1&#39;}"></div><p data-grid-data-other="no"></p><div data-grid-data="{}"></div>';

        $this->assertSame(['{"a":"x & y","b":\'1\'}', '{}'], Html::gridData($html));
        $this->assertSame([], Html::gridData('<div></div>'));
    }

    public function test_title_prefers_the_first_h1_and_falls_back_to_the_title_element(): void
    {
        $this->assertSame('Groente & fruit', Html::title('<title>T</title><h1 class="x">Groente &amp; <b>fruit</b></h1><h1>Other</h1>'));
        $this->assertSame('Only title', Html::title('<html><title> Only   title </title></html>'));
        $this->assertSame('Fallback', Html::title('<h1> <span></span> </h1><title>Fallback</title>'));
        $this->assertNull(Html::title('<html><body>nothing</body></html>'));
        $this->assertNull(Html::title('<h10>not a heading</h10>'));
    }
}
