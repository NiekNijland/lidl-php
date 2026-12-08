<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Resource;

use NiekNijland\Lidl\Data\Coordinates;
use NiekNijland\Lidl\Data\Store;
use NiekNijland\Lidl\Data\StorePage;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Geocoding\GeocoderInterface;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\StoreFactory;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StoresTest extends TestCase
{
    use LidlAssertions;

    private const string STORES_URL = 'https://live.api.schwarz/odj/stores-api/v2/myapi/stores-frontend/stores?limit=%d&offset=0&country_code=NL&type=STORE&expand=GENERAL_HOURS&%s';

    private const string PAGE = '/s/nl-NL/winkel/amsterdam/hemonylaan-25a/';

    public function test_near_requests_the_documented_url_with_the_store_key(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::STORES_PATH, GoldenCases::jsonResponse('stores-nearby.json'));

        $stores = $fake->client()->stores()->near(52.3676, 4.9041);

        $this->assertCount(3, $stores);
        $request = $fake->transport->requests()[0];
        $this->assertSame(sprintf(self::STORES_URL, 10, 'nearby=52.3676%2C4.9041%3A5'), $request->url);
        $this->assertSame(FakeLidl::FAKE_STORES_API_KEY, $request->header('x-apikey'));
        $this->assertSame('application/json', $request->header('Accept'));
        $this->assertSame('NL00135', $stores[0]->id);
        $this->assertSame(1.1, $stores[0]->distanceKm);
        $this->assertSame(['NL00135', 'NL00624', 'NL00423'], array_map(static fn (Store $store): string => $store->id, $stores));
    }

    public function test_near_formats_coordinates_radius_and_limit(): void
    {
        $fake = new FakeLidl;
        $fake->seedStores([]);

        $this->assertSame([], $fake->client()->stores()->near(52.123456789, -4.0, 50, 250));

        $this->assertSame(sprintf(self::STORES_URL, 250, 'nearby=52.123457%2C-4%3A50'), $fake->transport->requests()[0]->url);
    }

    /**
     * @return iterable<string, array{0: float, 1: float, 2: int, 3: int}>
     */
    public static function invalidNearArguments(): iterable
    {
        yield 'latitude too high' => [90.5, 4.0, 5, 10];
        yield 'latitude too low' => [-91.0, 4.0, 5, 10];
        yield 'latitude NaN' => [NAN, 4.0, 5, 10];
        yield 'longitude too high' => [52.0, 181.0, 5, 10];
        yield 'longitude infinite' => [52.0, INF, 5, 10];
        yield 'radius zero' => [52.0, 4.0, 0, 10];
        yield 'radius too large' => [52.0, 4.0, 51, 10];
        yield 'limit zero' => [52.0, 4.0, 5, 0];
        yield 'limit too large' => [52.0, 4.0, 5, 251];
    }

    #[DataProvider('invalidNearArguments')]
    public function test_invalid_arguments_fail_before_any_io(float $latitude, float $longitude, int $radius, int $limit): void
    {
        $fake = new FakeLidl(options: ['storesApiKey' => null]);

        $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->stores()->near($latitude, $longitude, $radius, $limit));

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_get_requests_one_store_by_object_number(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::STORES_PATH, GoldenCases::jsonResponse('store-single-NL00135.json'));

        $store = $fake->client()->stores()->get('NL00135');

        $this->assertSame(sprintf(self::STORES_URL, 1, 'object_number=NL00135'), $fake->transport->requests()[0]->url);
        $this->assertSame('Amsterdam', $store->name);
        $this->assertSame('Hemonylaan', $store->street);
        $this->assertSame('25A', $store->houseNumber);
        $this->assertSame('1074 BJ', $store->postalCode);
        $this->assertSame(52.35791, $store->latitude);
        $this->assertNull($store->distanceKm);
        $this->assertSame('open', $store->status);
        $this->assertSame('Europe/Amsterdam', $store->timeZone);
        $this->assertCount(7, $store->openingDays);
        $this->assertSame('SUNDAY_REPEAT', $store->openingDays[5]->reason);
        $this->assertSame('2026-12-13T09:00:00', $store->openingDays[5]->ranges[0]->from);
        $this->assertSame(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], array_keys($store->regularHours ?? []));
        $this->assertSame('09:00', $store->regularHours['sunday'][0]->from ?? null);
        $this->assertSame(4, $store->offerRegion);
        $this->assertSame('4 - Almere', $store->offerRegionName);
        $this->assertSame(['shopNGo', 'lidlPlus', 'bake'], $store->services);
        $this->assertSame('2026-12-06T03:12:51Z', $store->modifiedAt);
    }

    public function test_an_unknown_store_is_not_found_and_validation_comes_first(): void
    {
        $fake = new FakeLidl;
        $fake->seedStores([]);

        $error = $this->assertLidlError(Reason::NotFound, static fn (): Store => $fake->client()->stores()->get('NL99999'));
        $this->assertSame('Store not found.', $error->getMessage());

        $before = count($fake->transport->requests());
        foreach (['', 'nl00135', 'NL0013', 'NL001355', "NL00135\n", 'NL00135&limit=9'] as $value) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): Store => $fake->client()->stores()->get($value));
        }

        $this->assertCount($before, $fake->transport->requests());
    }

    public function test_the_stores_fixture_with_a_missing_distance_and_total_maps(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::STORES_PATH, GoldenCases::jsonResponse('stores-total.json'));

        $store = $fake->client()->stores()->near(53.1, 6.1)[0];

        $this->assertSame('NL00103', $store->id);
        $this->assertNull($store->regularHours);
        $this->assertNull($store->distanceKm);
        $this->assertSame(['eCharger', 'shopNGo', 'lidlPlus', 'bake'], $store->services);
        $this->assertSame(1, $store->offerRegion);
    }

    public function test_optional_store_fields_become_null_and_empty_regular_hours_stay_an_object(): void
    {
        $fake = new FakeLidl;
        $fake->seedStores([
            ['objectNumber' => 'NL00001', 'storeName' => 'X', 'address' => ['latitude' => 'north', 'longitude' => 4, 'streetName' => 7], 'generalOpeningHours' => ['regular' => []], 'marketingData' => ['offerRegion' => 'x', 'infoIcons' => [['name' => 'a'], ['name' => 5], ['id' => 1]]], 'distance' => '3'],
            ['objectNumber' => 'NL00002', 'storeName' => 'Y', 'generalOpeningHours' => ['regular' => ['monday' => []]]],
        ]);

        $stores = $fake->client()->stores()->near(52.0, 4.0);

        $this->assertNull($stores[0]->latitude);
        $this->assertSame(4, $stores[0]->longitude);
        $this->assertNull($stores[0]->street);
        $this->assertNull($stores[0]->distanceKm);
        $this->assertNull($stores[0]->offerRegion);
        $this->assertSame(['a'], $stores[0]->services);
        $this->assertSame([], $stores[0]->openingDays);
        $this->assertStringContainsString('"regularHours": {}', json_encode($stores[0], JSON_PRETTY_PRINT) ?: '');
        $this->assertStringContainsString('"monday": []', json_encode($stores[1], JSON_PRETTY_PRINT) ?: '');
        $this->assertStringContainsString('"regularHours": null', json_encode(new Store('NL00003', 'Z', null, null, null, null, null, null, null, null, null, null, null, [], null, null, null, [], null), JSON_PRETTY_PRINT) ?: '');
    }

    /**
     * @return iterable<string, array{0: array<array-key, mixed>}>
     */
    public static function malformedStoreBodies(): iterable
    {
        yield 'no items' => [['meta' => ['total' => 0]]];
        yield 'items is an object' => [['items' => ['a' => []]]];
        yield 'items is a string' => [['items' => 'none']];
        yield 'item is not an object' => [['items' => ['NL00001']]];
        yield 'item without object number' => [['items' => [['storeName' => 'X']]]];
        yield 'item without name' => [['items' => [['objectNumber' => 'NL00001']]]];
        yield 'object number wrong type' => [['items' => [['objectNumber' => 1, 'storeName' => 'X']]]];
        yield 'address is a string' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'address' => 'here']]]];
        yield 'opening hours items is a string' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'openingHours' => ['items' => 'x']]]]];
        yield 'time range without to' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'openingHours' => ['items' => [['date' => 'd', 'timeRanges' => [['from' => 'a']]]]]]]]];
        yield 'regular hours is a string' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'generalOpeningHours' => ['regular' => 'x']]]]];
        yield 'regular day is a string' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'generalOpeningHours' => ['regular' => ['monday' => 'x']]]]]];
        yield 'info icons is a string' => [['items' => [['objectNumber' => 'NL00001', 'storeName' => 'X', 'marketingData' => ['infoIcons' => 'x']]]]];
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    #[DataProvider('malformedStoreBodies')]
    public function test_malformed_upstream_data_fails_the_whole_call(array $body): void
    {
        $fake = new FakeLidl;
        $fake->respond(FakeLidl::STORES_PATH, $body);

        $this->assertLidlError(Reason::InvalidResponse, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));
    }

    public function test_postal_codes_are_normalised_geocoded_and_searched(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on('/bzk/locatieserver/search/v3_1/free', GoldenCases::jsonResponse('pdok-postcode-1012JS.json'));
        $fake->transport->on(FakeLidl::STORES_PATH, GoldenCases::jsonResponse('stores-nearby.json'));

        $stores = $fake->client()->stores()->byPostalCode('1012 js', 3, 3);

        $this->assertCount(3, $stores);
        $this->assertSame('https://api.pdok.nl/bzk/locatieserver/search/v3_1/free?q=1012JS&rows=1&fq=type%3Apostcode&fl=weergavenaam%2Ccentroide_ll%2Ctype', $fake->transport->requests()[0]->url);
        $this->assertSame(sprintf(self::STORES_URL, 3, 'nearby=52.372911%2C4.894106%3A3'), $fake->transport->requests()[1]->url);
        $this->assertNull($fake->transport->requests()[0]->header('x-apikey'));
        $this->assertSame([500], $fake->clock->sleeps());
    }

    public function test_the_geocoder_is_injectable_and_receives_the_normalised_postal_code(): void
    {
        $geocoder = new class implements GeocoderInterface
        {
            public ?string $received = null;

            public function locate(string $postalCode): Coordinates
            {
                $this->received = $postalCode;

                return new Coordinates(51.5, 5.25);
            }
        };
        $fake = new FakeLidl(options: ['geocoder' => $geocoder]);
        $fake->seedStores([]);

        $fake->client()->stores()->byPostalCode('5611 aa');

        $this->assertSame('5611AA', $geocoder->received);
        $this->assertCount(1, $fake->transport->requests());
        $this->assertStringContainsString('nearby=51.5%2C5.25%3A5', $fake->transport->requests()[0]->url);
    }

    public function test_postal_code_errors_come_before_any_io(): void
    {
        $fake = new FakeLidl;

        foreach (['', '12345', '1012', 'AB1012', '0123 AB', "1012JS\n"] as $postalCode) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->stores()->byPostalCode($postalCode));
        }

        $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->stores()->byPostalCode('1012JS', 51));
        $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->stores()->byPostalCode('1012JS', 5, 251));
        $this->assertSame([], $fake->transport->requests());
    }

    public function test_an_unknown_postal_code_is_not_found(): void
    {
        $fake = new FakeLidl;
        $fake->respond('/bzk/locatieserver/search/v3_1/free', ['response' => ['numFound' => 0, 'docs' => []]]);

        $error = $this->assertLidlError(Reason::NotFound, static fn (): array => $fake->client()->stores()->byPostalCode('9999 ZZ'));

        $this->assertSame('Postal code not found.', $error->getMessage());
        $this->assertStringNotContainsString('9999', $error->getMessage());
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_store_errors_never_contain_the_store_key_or_urls(): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        $fake->transport->always(FakeLidl::STORES_PATH, new Response(500, 'x-apikey '.FakeLidl::FAKE_STORES_API_KEY));

        $error = $this->assertLidlError(Reason::Upstream, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));

        $this->assertStringNotContainsString(FakeLidl::FAKE_STORES_API_KEY, (string) $error);
        $this->assertStringNotContainsString('schwarz', $error->getMessage());
    }

    public function test_page_reads_the_json_ld_of_a_store_page_without_a_key(): void
    {
        $fake = new FakeLidl(options: ['storesApiKey' => null]);
        $fake->transport->queue(GoldenCases::htmlResponse('store-page-amsterdam-hemonylaan-25a.html'));

        $page = $fake->client()->stores()->page(self::PAGE);

        $this->assertSame('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a/', $page->url);
        $this->assertSame('Lidl - Amsterdam, Hemonylaan 25A', $page->name);
        $this->assertSame('Provincie Noord-Holland', $page->region);
        $this->assertSame(['Zelfscankassa’s', 'Lidl Plus', 'Warme Bakker'], $page->services);
        $this->assertCount(2, $page->openingHours);
        $this->assertSame(['Sunday'], $page->openingHours[1]->days);
        $this->assertCount(1, $fake->transport->requests());
        $this->assertSame('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a/', $fake->transport->requests()[0]->url);
        $this->assertNull($fake->transport->requests()[0]->header('x-apikey'));
    }

    public function test_page_accepts_urls_and_paths_without_a_trailing_slash(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::store());
        $fake->seedPage(PageFactory::store());

        $this->assertSame('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a', $fake->client()->stores()->page('/s/nl-NL/winkel/amsterdam/hemonylaan-25a')->url);
        $this->assertSame('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a/', $fake->client()->stores()->page('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a/')->url);
    }

    public function test_page_rejects_hostile_paths_before_any_io(): void
    {
        $fake = new FakeLidl;

        foreach (['/s/nl-NL/winkel/amsterdam/hemonylaan-25a/?x=1', '/s/nl-NL/winkel/', '/user-api/x', 'https://evil.example/s/nl-NL/winkel/a/b/', ''] as $path) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): StorePage => $fake->client()->stores()->page($path));
        }

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_page_without_a_grocery_store_object_means_the_layout_changed(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::withJsonLd(['@type' => 'Organization', 'name' => 'Lidl']));

        $error = $this->assertLidlError(Reason::InvalidResponse, static fn (): StorePage => $fake->client()->stores()->page(self::PAGE));

        $this->assertSame('The Lidl page layout changed.', $error->getMessage());
    }

    public function test_page_takes_the_first_grocery_store_and_tolerates_single_objects_and_missing_parts(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::withJsonLd(['@type' => 'Organization'], 'a')
            .PageFactory::withJsonLd([
                '@type' => 'GroceryStore',
                'name' => 'First',
                'hasOfferCatalog' => ['itemListElement' => ['itemOffered' => ['name' => 'Bakery']]],
                'openingHoursSpecification' => ['dayOfWeek' => 'Monday', 'opens' => '08:00', 'closes' => 5],
                'geo' => ['latitude' => '52', 'longitude' => 4],
            ])
            .PageFactory::withJsonLd(['@type' => 'GroceryStore', 'name' => 'Second']));

        $page = $fake->client()->stores()->page(self::PAGE);

        $this->assertSame('First', $page->name);
        $this->assertSame(['Bakery'], $page->services);
        $this->assertSame(['Monday'], $page->openingHours[0]->days);
        $this->assertNull($page->openingHours[0]->closes);
        $this->assertNull($page->latitude);
        $this->assertSame(4, $page->longitude);
        $this->assertNull($page->street);
    }

    public function test_page_with_malformed_parts_fails(): void
    {
        foreach ([
            ['address' => 'x'],
            ['openingHoursSpecification' => [['dayOfWeek' => ['a' => 'b']]]],
            ['hasOfferCatalog' => 'x'],
        ] as $extra) {
            $fake = new FakeLidl;
            $fake->seedPage(PageFactory::withJsonLd(['@type' => 'GroceryStore', ...$extra]));

            $this->assertLidlError(Reason::InvalidResponse, static fn (): StorePage => $fake->client()->stores()->page(self::PAGE));
        }
    }

    public function test_page_failures_are_reported(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(Response::html('<title>x</title>', 404));

        $error = $this->assertLidlError(Reason::NotFound, static fn (): StorePage => $fake->client()->stores()->page(self::PAGE));

        $this->assertInstanceOf(LidlException::class, $error);
    }

    public function test_the_store_factory_builds_items_the_client_maps(): void
    {
        $fake = new FakeLidl;
        $fake->seedStores([StoreFactory::item('NL00001', 'Utrecht', 52.09, 5.12, 2.5)]);

        $store = $fake->client()->stores()->near(52.09, 5.12)[0];

        $this->assertSame('Utrecht', $store->name);
        $this->assertSame(2.5, $store->distanceKm);
        $this->assertSame(['lidlPlus'], $store->services);
    }
}
