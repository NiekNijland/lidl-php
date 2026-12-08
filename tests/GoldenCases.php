<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Geocoding\PdokGeocoder;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Support\CanonicalJson;
use NiekNijland\Lidl\Testing\FakeClock;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\FakeTransport;
use RuntimeException;

/**
 * Produces the golden files from the fixtures through the real client. golden/ must stay byte-identical across the
 * PHP, Go and Rust ports.
 */
final class GoldenCases
{
    public const string GROENTEN_FRUIT = '/h/groenten-fruit/h10071012';

    public const string KAAS_ZUIVEL_EIEREN = '/h/kaas-zuivel-eieren/h10095761';

    public static function fixture(string $name): string
    {
        $contents = file_get_contents(__DIR__.'/Fixtures/'.$name);

        if ($contents === false) {
            throw new RuntimeException('Missing fixture '.$name);
        }

        return $contents;
    }

    public static function jsonResponse(string $fixture, int $status = 200): Response
    {
        return new Response($status, self::fixture($fixture), ['content-type' => 'application/json']);
    }

    public static function htmlResponse(string $fixture): Response
    {
        return new Response(200, self::fixture($fixture), ['content-type' => 'text/html; charset=utf-8']);
    }

    /**
     * @return array<string, string> golden file name => canonical JSON
     */
    public static function all(): array
    {
        return [
            'leaflet.json' => self::leaflet(),
            'stores-near.json' => self::storesNear(),
            'store.json' => self::store(),
            'store-page.json' => self::storePage(),
            'category-groenten-fruit.json' => self::category(self::GROENTEN_FRUIT, 'category-groenten-fruit.html'),
            'category-kaas-zuivel-eieren.json' => self::category(self::KAAS_ZUIVEL_EIEREN, 'category-kaas-zuivel-eieren.html'),
            'category-nonfood.json' => self::category('/h/vershoudbakjes-en-voorraadpotten/h10070711', 'category-nonfood-vershoudbakjes.html'),
            'product-food.json' => self::product('/p/avocado-ready-to-eat/p11150915', 'product-food-11150915.html'),
            'product-nonfood.json' => self::product('/p/livarno-home-kunstkerstboom-180-cm/p100395734', 'product-nonfood-100395734.html'),
            'offers.json' => self::offers(),
            'geocode.json' => self::geocode(),
        ];
    }

    private static function leaflet(): string
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, self::jsonResponse('flyer-hah-wk50-2026.json'));

        return CanonicalJson::encode($fake->client()->leaflets()->get('hah-wk50-2026'));
    }

    private static function storesNear(): string
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::STORES_PATH, self::jsonResponse('stores-nearby.json'));

        return CanonicalJson::encode($fake->client()->stores()->near(52.3676, 4.9041, 5, 3));
    }

    private static function store(): string
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::STORES_PATH, self::jsonResponse('store-single-NL00135.json'));

        return CanonicalJson::encode($fake->client()->stores()->get('NL00135'));
    }

    private static function storePage(): string
    {
        $fake = new FakeLidl;
        $fake->transport->queue(self::htmlResponse('store-page-amsterdam-hemonylaan-25a.html'));

        return CanonicalJson::encode($fake->client()->stores()->page('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/'));
    }

    private static function category(string $path, string $fixture): string
    {
        $fake = new FakeLidl;
        $fake->transport->queue(self::htmlResponse($fixture));

        return CanonicalJson::encode($fake->client()->catalogue()->category($path));
    }

    private static function product(string $path, string $fixture): string
    {
        $fake = new FakeLidl;
        $fake->transport->queue(self::htmlResponse($fixture));

        return CanonicalJson::encode($fake->client()->catalogue()->product($path));
    }

    private static function offers(): string
    {
        $fake = new FakeLidl;
        $fake->transport->queue(self::htmlResponse('category-groenten-fruit.html'), self::htmlResponse('category-kaas-zuivel-eieren.html'));

        return CanonicalJson::encode($fake->client()->offers()->current([self::GROENTEN_FRUIT, self::KAAS_ZUIVEL_EIEREN]));
    }

    private static function geocode(): string
    {
        $transport = (new FakeTransport)->on('/bzk/locatieserver/search/v3_1/free', self::jsonResponse('pdok-postcode-1012JS.json'));
        $config = new Config(transport: $transport, clock: new FakeClock);

        return CanonicalJson::encode((new PdokGeocoder(new HttpClient($transport, new FakeClock, $config), $config))->locate('1012JS'));
    }
}
