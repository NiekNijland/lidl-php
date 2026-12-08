<?php

declare(strict_types=1);

namespace NiekNijland\Lidl;

use NiekNijland\Lidl\Geocoding\PdokGeocoder;
use NiekNijland\Lidl\Http\GuzzleTransport;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Http\StoreKey;
use NiekNijland\Lidl\Resource\Catalogue;
use NiekNijland\Lidl\Resource\Leaflets;
use NiekNijland\Lidl\Resource\Offers;
use NiekNijland\Lidl\Resource\Stores;
use NiekNijland\Lidl\Support\SystemClock;

/**
 * Unofficial, read-only, anonymous client for Lidl Netherlands (lidl.nl): the weekly folder, stores with opening
 * hours, the in-store catalogue pages, product pages and a derived "current offers" helper.
 */
final readonly class Lidl
{
    private Leaflets $leaflets;

    private Stores $stores;

    private Catalogue $catalogue;

    private Offers $offers;

    public function __construct(Config $config = new Config)
    {
        $clock = $config->clock ?? new SystemClock;
        $http = new HttpClient($config->transport ?? new GuzzleTransport, $clock, $config);

        $this->leaflets = new Leaflets($http, $clock, $config);
        $this->stores = new Stores($http, new StoreKey($http, $config), $config->geocoder ?? new PdokGeocoder($http, $config), $config);
        $this->catalogue = new Catalogue($http);
        $this->offers = new Offers($this->catalogue);
    }

    public function leaflets(): Leaflets
    {
        return $this->leaflets;
    }

    public function stores(): Stores
    {
        return $this->stores;
    }

    public function catalogue(): Catalogue
    {
        return $this->catalogue;
    }

    public function offers(): Offers
    {
        return $this->offers;
    }
}
