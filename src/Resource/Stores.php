<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Resource;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Data\Store;
use NiekNijland\Lidl\Data\StorePage;
use NiekNijland\Lidl\Data\StorePageHours;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Geocoding\GeocoderInterface;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Http\StoreKey;
use NiekNijland\Lidl\Support\Html;
use NiekNijland\Lidl\Support\Input;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;
use stdClass;

/**
 * Stores with opening hours. The JSON API needs the site's own store key (see StoreKey); page() is the keyless
 * fallback that reads the JSON-LD of a store page.
 */
final readonly class Stores
{
    private const string FAILED_KEY_MARKER = 'FailedToResolveAPIKey';

    public function __construct(
        private HttpClient $http,
        private StoreKey $key,
        private GeocoderInterface $geocoder,
        private Config $config,
    ) {}

    /**
     * Stores within $radiusKm of a point, nearest first.
     *
     * @return list<Store>
     */
    public function near(float $latitude, float $longitude, int $radiusKm = 5, int $limit = 10): array
    {
        Input::latitude($latitude);
        Input::longitude($longitude);
        Input::radiusKm($radiusKm);
        Input::limit($limit);

        return array_map(Store::fromArray(...), $this->items($limit, ['nearby' => Text::coordinate($latitude).','.Text::coordinate($longitude).':'.$radiusKm]));
    }

    /**
     * Stores near a Dutch postal code (geocoded with the injected GeocoderInterface, PDOK by default).
     *
     * @return list<Store>
     */
    public function byPostalCode(string $postalCode, int $radiusKm = 5, int $limit = 10): array
    {
        $normalised = Input::postalCode($postalCode);
        Input::radiusKm($radiusKm);
        Input::limit($limit);

        $location = $this->geocoder->locate($normalised);

        return $this->near($location->latitude, $location->longitude, $radiusKm, $limit);
    }

    /**
     * One store by object number (for example NL00135); reason not_found when there is none.
     */
    public function get(string $objectNumber): Store
    {
        $items = $this->items(1, ['object_number' => Input::objectNumber($objectNumber)]);

        if ($items === []) {
            throw LidlException::notFound('Store not found.');
        }

        return Store::fromArray($items[0]);
    }

    /**
     * Reads the JSON-LD of a store page (no store key needed): address, coordinates, services and regular hours.
     */
    public function page(string $path): StorePage
    {
        $path = Input::storePagePath($path);
        $html = $this->http->getPage($path, Input::STORE_PAGE_PATTERN);
        $store = Html::firstJsonLdOfType($html, 'GroceryStore');

        if ($store === null) {
            throw LidlException::layoutChanged();
        }

        $address = $this->section($store['address'] ?? null);
        $geo = $this->section($store['geo'] ?? null);

        return new StorePage(
            url: Text::CANONICAL_ORIGIN.$path,
            name: Json::optionalString($store['name'] ?? null),
            street: Json::optionalString($address['streetAddress'] ?? null),
            city: Json::optionalString($address['addressLocality'] ?? null),
            region: Json::optionalString($address['addressRegion'] ?? null),
            postalCode: Json::optionalString($address['postalCode'] ?? null),
            latitude: Json::optionalNumber($geo['latitude'] ?? null),
            longitude: Json::optionalNumber($geo['longitude'] ?? null),
            services: $this->services($store['hasOfferCatalog'] ?? null),
            openingHours: $this->openingHours($store['openingHoursSpecification'] ?? null),
        );
    }

    /**
     * @param  array<string, string>  $filter
     * @return list<array<string, mixed>>
     */
    private function items(int $limit, array $filter): array
    {
        $query = http_build_query(
            ['limit' => $limit, 'offset' => 0, 'country_code' => 'NL', 'type' => 'STORE', 'expand' => 'GENERAL_HOURS', ...$filter],
            '',
            '&',
            PHP_QUERY_RFC3986,
        );
        $url = $this->config->storesBaseUrl.'/odj/stores-api/v2/myapi/stores-frontend/stores?'.$query;

        $body = $this->request($url);
        $items = $body['items'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw LidlException::malformed();
        }

        return Json::objects($items);
    }

    /**
     * @return array<string, mixed>
     */
    private function request(string $url): array
    {
        $rediscovered = false;

        while (true) {
            $response = $this->http->exchange($url, 'application/json', ['x-apikey' => $this->key->current()]);

            if ($response->status !== 401) {
                return $this->http->decodeJson($response);
            }

            if ($this->key->isUserSupplied()) {
                throw new LidlException(Reason::Authentication, 'Lidl rejected the supplied store API key.', 401);
            }

            if (! str_contains($response->body, self::FAILED_KEY_MARKER)) {
                throw $this->http->failure($response);
            }

            if ($rediscovered) {
                throw new LidlException(Reason::KeyUnavailable, 'The Lidl store API key was rejected after rediscovery. Supply stores_api_key.', 401);
            }

            $rediscovered = true;
            $this->key->forget();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function section(mixed $value): array
    {
        return $value === null ? [] : Json::object($value);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listOf(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return $value instanceof stdClass || (is_array($value) && ! array_is_list($value)) ? [Json::object($value)] : Json::objects($value);
    }

    /**
     * @return list<string>
     */
    private function services(mixed $catalogs): array
    {
        $services = [];

        foreach ($this->listOf($catalogs) as $catalog) {
            foreach ($this->listOf($catalog['itemListElement'] ?? null) as $offer) {
                $name = $this->section($offer['itemOffered'] ?? null)['name'] ?? null;

                if (is_string($name)) {
                    $services[] = $name;
                }
            }
        }

        return $services;
    }

    /**
     * @return list<StorePageHours>
     */
    private function openingHours(mixed $specifications): array
    {
        $hours = [];

        foreach ($this->listOf($specifications) as $specification) {
            $days = $specification['dayOfWeek'] ?? [];
            $days = is_string($days) ? [$days] : $days;

            if (! is_array($days) || ! array_is_list($days)) {
                throw LidlException::malformed();
            }

            $hours[] = new StorePageHours(
                array_values(array_filter($days, is_string(...))),
                Json::optionalString($specification['opens'] ?? null),
                Json::optionalString($specification['closes'] ?? null),
            );
        }

        return $hours;
    }
}
