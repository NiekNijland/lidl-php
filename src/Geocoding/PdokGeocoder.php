<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Geocoding;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Data\Coordinates;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Support\Json;

/**
 * Resolves postal codes with PDOK Locatieserver, the open Dutch government geocoder. The postal code is only sent in
 * the request URL and never logged or put in an error.
 */
final readonly class PdokGeocoder implements GeocoderInterface
{
    public function __construct(
        private HttpClient $http,
        private Config $config,
    ) {}

    public function locate(string $postalCode): Coordinates
    {
        $query = http_build_query([
            'q' => $postalCode,
            'rows' => 1,
            'fq' => 'type:postcode',
            'fl' => 'weergavenaam,centroide_ll,type',
        ], '', '&', PHP_QUERY_RFC3986);

        $body = $this->http->getJson($this->config->geocoderBaseUrl.'/bzk/locatieserver/search/v3_1/free?'.$query);
        $response = $body['response'] ?? null;

        if ($response === null) {
            throw LidlException::malformed();
        }

        $docs = Json::object($response)['docs'] ?? null;

        if (! is_array($docs) || ! array_is_list($docs)) {
            throw LidlException::malformed();
        }

        $point = $docs === [] ? null : (Json::object($docs[0])['centroide_ll'] ?? null);

        if (! is_string($point) || preg_match('/^POINT\((-?[0-9]+(?:\.[0-9]+)?) (-?[0-9]+(?:\.[0-9]+)?)\)$/D', $point, $match) !== 1) {
            throw LidlException::notFound('Postal code not found.');
        }

        $longitude = (float) $match[1];
        $latitude = (float) $match[2];

        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            throw LidlException::notFound('Postal code not found.');
        }

        return new Coordinates($latitude, $longitude);
    }
}
