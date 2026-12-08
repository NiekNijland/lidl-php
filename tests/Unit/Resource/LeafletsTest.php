<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Resource;

use DateTimeImmutable;
use DateTimeZone;
use NiekNijland\Lidl\Data\Leaflet;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\LeafletFactory;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LeafletsTest extends TestCase
{
    use LidlAssertions;

    /**
     * @return list<string>
     */
    private function requestedSlugs(FakeLidl $fake): array
    {
        return array_map(static function (string $url): string {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            return (string) $query['flyer_identifier'];
        }, $fake->transport->urls());
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function weekSlugs(): iterable
    {
        yield 'a normal week' => ['2026-12-08', 'hah-wk50-2026'];
        yield 'monday of week 50' => ['2026-12-07', 'hah-wk50-2026'];
        yield 'sunday of week 50' => ['2026-12-13', 'hah-wk50-2026'];
        yield 'monday of week 51' => ['2026-12-14', 'hah-wk51-2026'];
        yield 'last thursday of 2026 is week 53' => ['2026-12-31', 'hah-wk53-2026'];
        yield 'new year day 2027 still belongs to week 53 of 2026' => ['2027-01-01', 'hah-wk53-2026'];
        yield 'sunday 3 january 2027 too' => ['2027-01-03', 'hah-wk53-2026'];
        yield 'monday 4 january 2027 starts week 1' => ['2027-01-04', 'hah-wk01-2027'];
        yield 'monday 30 december 2024 is already week 1 of 2025' => ['2024-12-30', 'hah-wk01-2025'];
        yield 'sunday 3 january 2021 is week 53 of 2020' => ['2021-01-03', 'hah-wk53-2020'];
        yield 'week 9 is padded' => ['2026-03-02', 'hah-wk10-2026'];
        yield 'last day of week 9' => ['2026-03-01', 'hah-wk09-2026'];
        yield 'leap day' => ['2028-02-29', 'hah-wk09-2028'];
    }

    #[DataProvider('weekSlugs')]
    public function test_the_slug_is_computed_from_the_iso_week_and_iso_year(string $date, string $slug): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer());

        $leaflet = $fake->client()->leaflets()->current($date);

        $this->assertSame($slug, $leaflet->slug);
        $this->assertSame([$slug], $this->requestedSlugs($fake));
    }

    public function test_a_datetime_is_converted_to_the_amsterdam_calendar_date(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer());

        $fake->client()->leaflets()->current(new DateTimeImmutable('2026-12-06 23:30:00', new DateTimeZone('UTC')));

        $this->assertSame(['hah-wk50-2026'], $this->requestedSlugs($fake));
    }

    public function test_a_datetime_late_on_sunday_in_another_zone_is_still_monday_in_amsterdam_when_it_is(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer());

        $fake->client()->leaflets()->current(new DateTimeImmutable('2026-12-06 22:30:00', new DateTimeZone('UTC')));

        $this->assertSame(['hah-wk49-2026'], $this->requestedSlugs($fake));
    }

    public function test_the_default_date_is_today_in_amsterdam_from_the_injected_clock(): void
    {
        $fake = new FakeLidl(gmmktime(23, 30, 0, 12, 6, 2026));
        $fake->seedLeaflet(LeafletFactory::flyer());

        $fake->client()->leaflets()->current();

        $this->assertSame(['hah-wk50-2026'], $this->requestedSlugs($fake));
    }

    public function test_weeks_one_to_nine_try_the_padded_slug_first_and_then_the_unpadded_one(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, Response::json(['success' => false], 404), Response::json(['success' => true, 'flyer' => LeafletFactory::flyer()]));

        $leaflet = $fake->client()->leaflets()->current('2026-01-28');

        $this->assertSame('hah-wk5-2026', $leaflet->slug);
        $this->assertSame(['hah-wk05-2026', 'hah-wk5-2026'], $this->requestedSlugs($fake));
        $this->assertSame([500], $fake->clock->sleeps());
    }

    public function test_the_padded_slug_wins_when_it_exists(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer());

        $this->assertSame('hah-wk05-2026', $fake->client()->leaflets()->current('2026-01-28')->slug);
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_no_folder_for_the_week_is_not_found_after_the_last_attempt(): void
    {
        $early = new FakeLidl;
        $early->transport->on(FakeLidl::LEAFLET_PATH, Response::json(['success' => false], 404), Response::json(['success' => false], 404));
        $error = $this->assertLidlError(Reason::NotFound, static fn (): Leaflet => $early->client()->leaflets()->current('2026-01-28'));
        $this->assertSame('No folder is published for this week.', $error->getMessage());
        $this->assertCount(2, $early->transport->requests());

        $late = new FakeLidl;
        $late->seedMissingLeaflet();
        $error = $this->assertLidlError(Reason::NotFound, static fn (): Leaflet => $late->client()->leaflets()->current('2026-12-14'));
        $this->assertSame('No folder is published for this week.', $error->getMessage());
        $this->assertCount(1, $late->transport->requests());
    }

    public function test_other_errors_do_not_trigger_the_unpadded_fallback(): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 1]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(403, ''), Response::json(['success' => true, 'flyer' => LeafletFactory::flyer()]));

        $this->assertLidlError(Reason::AccessDenied, static fn (): Leaflet => $fake->client()->leaflets()->current('2026-01-28'));
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_invalid_dates_are_rejected_before_any_request(): void
    {
        $fake = new FakeLidl;

        foreach (['2026-02-30', '2026-13-01', '26-01-01', '2026-1-1', 'tomorrow', '', "2026-12-08\n", '2026/12/08'] as $date) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): Leaflet => $fake->client()->leaflets()->current($date));
        }

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_get_validates_the_slug_before_any_request(): void
    {
        $fake = new FakeLidl;

        foreach (['', 'a', 'HAH-WK50', 'a&flyer_identifier=b', '../etc', str_repeat('a', 81)] as $slug) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): Leaflet => $fake->client()->leaflets()->get($slug));
        }

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_get_maps_an_unknown_folder_to_not_found(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, GoldenCases::jsonResponse('flyer-error-404.json', 404));

        $error = $this->assertLidlError(Reason::NotFound, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk49-2026'));

        $this->assertSame('Folder not found.', $error->getMessage());
        $this->assertSame(404, $error->status);
    }

    public function test_a_400_from_the_leaflet_service_is_an_upstream_error(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, GoldenCases::jsonResponse('flyer-error-400.json', 400));

        $error = $this->assertLidlError(Reason::Upstream, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame(400, $error->status);
        $this->assertStringNotContainsString('flyer_identifier', $error->getMessage());
    }

    public function test_the_fixture_maps_pages_products_and_related_folders(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, GoldenCases::jsonResponse('flyer-hah-wk50-2026.json'));

        $leaflet = $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame('hah-wk50-2026', $leaflet->slug);
        $this->assertSame('01a22ca1-5c4c-7877-ac31-70751c493070', $leaflet->id);
        $this->assertTrue($leaflet->isActive);
        $this->assertSame('2026-12-07', $leaflet->offerStartDate);
        $this->assertCount(4, $leaflet->pages);
        $this->assertSame('100397597', $leaflet->pages[0]->links[0]->productId);
        $this->assertCount(6, $leaflet->products);
        $this->assertSame('100397597', $leaflet->products[0]->productId);
        $this->assertSame(1999, $leaflet->products[0]->priceCents);
        $this->assertSame('01a24141-ea52-7530-8aec-04d4bccd6805', $leaflet->products[1]->id);
        $this->assertSame('https://www.lidl.nl/p/hasbro-gezelschapsspellen/p100397597', $leaflet->products[0]->url);
        $this->assertStringContainsString('RECCO®', (string) $leaflet->products[1]->description);
        $this->assertStringNotContainsString('&reg;', (string) $leaflet->products[1]->description);
        $this->assertCount(4, $leaflet->related);
        $this->assertSame('hah-wk50-nf-2026', $leaflet->related[1]->slug);
        $this->assertStringContainsString('&Amp', (string) $leaflet->pages[1]->keyWords);
    }

    public function test_optional_fields_become_null_and_lists_stay_empty(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(['id' => 'abc', 'name' => 5, 'isActive' => 'yes', 'pages' => null, 'products' => [], 'relatedFlyers' => null]);

        $leaflet = $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertNull($leaflet->name);
        $this->assertNull($leaflet->isActive);
        $this->assertNull($leaflet->title);
        $this->assertSame([], $leaflet->pages);
        $this->assertSame([], $leaflet->products);
        $this->assertSame([], $leaflet->related);
        $this->assertStringContainsString('"products": []', json_encode($leaflet, JSON_PRETTY_PRINT) ?: '');
    }

    public function test_page_and_product_details(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer(pages: [
            ['number' => 3, 'width' => 100.0, 'height' => '200', 'type' => 7, 'links' => [['productDetails' => ['productId' => 12], 'url' => 5], ['productDetails' => ['title' => 'x']], ['displayType' => 'link']]],
        ], products: [
            'k1' => ['productId' => 77, 'title' => 'Thing', 'price' => 9.5, 'currencyText' => 'USD', 'canonicalUrl' => 'https://elsewhere.test/x', 'image' => 4],
            'k2' => ['productId' => '78', 'title' => 'Other', 'price' => 'free', 'canonicalUrl' => 'relative'],
        ]));

        $leaflet = $fake->client()->leaflets()->get('hah-wk50-2026');

        $page = $leaflet->pages[0];
        $this->assertSame(3, $page->number);
        $this->assertSame(100, $page->width);
        $this->assertSame(200, $page->height);
        $this->assertNull($page->type);
        $this->assertSame('12', $page->links[0]->productId);
        $this->assertNull($page->links[0]->url);
        $this->assertNull($page->links[1]->productId);
        $this->assertNull($page->links[2]->productId);
        $this->assertSame('77', $leaflet->products[0]->productId);
        $this->assertSame(950, $leaflet->products[0]->priceCents);
        $this->assertSame('USD', $leaflet->products[0]->currency);
        $this->assertSame('https://elsewhere.test/x', $leaflet->products[0]->url);
        $this->assertNull($leaflet->products[0]->imageUrl);
        $this->assertSame('k2', $leaflet->products[1]->id);
        $this->assertNull($leaflet->products[1]->priceCents);
        $this->assertSame('EUR', $leaflet->products[1]->currency);
        $this->assertNull($leaflet->products[1]->url);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function malformedBodies(): iterable
    {
        yield 'success false on a 200' => [['success' => false, 'flyer' => ['id' => 'x']]];
        yield 'success missing' => [['flyer' => ['id' => 'x']]];
        yield 'success as a string' => [['success' => 'true', 'flyer' => ['id' => 'x']]];
        yield 'no flyer' => [['success' => true]];
        yield 'flyer is a list' => [['success' => true, 'flyer' => [1, 2]]];
        yield 'flyer is a string' => [['success' => true, 'flyer' => 'x']];
        yield 'flyer without id' => [['success' => true, 'flyer' => ['name' => 'x']]];
        yield 'flyer id wrong type' => [['success' => true, 'flyer' => ['id' => 5]]];
        yield 'pages is a string' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => 'none']]];
        yield 'page is not an object' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => ['one']]]];
        yield 'page without number' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => [['width' => 1]]]]];
        yield 'page number wrong type' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => [['number' => '1']]]]];
        yield 'links is a string' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => [['number' => 1, 'links' => 'none']]]]];
        yield 'products is a list with items' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => [['productId' => '1', 'title' => 't']]]]];
        yield 'products is a string' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => 'none']]];
        yield 'product is not an object' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => ['k' => 'nope']]]];
        yield 'product without productId' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => ['k' => ['title' => 't']]]]];
        yield 'product with an empty productId' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => ['k' => ['productId' => '', 'title' => 't']]]]];
        yield 'product without title' => [['success' => true, 'flyer' => ['id' => 'x', 'products' => ['k' => ['productId' => '1']]]]];
        yield 'related is a string' => [['success' => true, 'flyer' => ['id' => 'x', 'relatedFlyers' => 'none']]];
        yield 'related without slug' => [['success' => true, 'flyer' => ['id' => 'x', 'relatedFlyers' => [['id' => 'y']]]]];
        yield 'product details is a string' => [['success' => true, 'flyer' => ['id' => 'x', 'pages' => [['number' => 1, 'links' => [['productDetails' => 'x']]]]]]];
    }

    #[DataProvider('malformedBodies')]
    public function test_malformed_upstream_data_fails_the_whole_call(mixed $body): void
    {
        $fake = new FakeLidl;
        $fake->respond(FakeLidl::LEAFLET_PATH, $body);

        $error = $this->assertLidlError(Reason::InvalidResponse, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame('Lidl returned an unexpected response shape. The upstream contract may have changed.', $error->getMessage());
    }
}
