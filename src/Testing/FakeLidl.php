<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Lidl;

/**
 * Everything a consumer needs to test code that uses Lidl without network or sleeping: a real client wired to a
 * scripted transport and a clock that records sleeps. The store key is a fake one, so no key discovery has to be
 * scripted (pass `storesApiKey: null` in $options to test discovery).
 */
final class FakeLidl
{
    public const string FAKE_STORES_API_KEY = 'test-key-000000000000000000000000';

    public const string LEAFLET_PATH = '/v4/flyer';

    public const string STORES_PATH = '/odj/stores-api/v2/myapi/stores-frontend/stores';

    public const string GEOCODER_PATH = '/bzk/locatieserver/search/v3_1/free';

    public readonly FakeTransport $transport;

    public readonly FakeClock $clock;

    private readonly Lidl $client;

    /**
     * @param  array<string, mixed>  $options  Config named arguments to override (for example readAttempts or requestInterval).
     */
    public function __construct(int $now = 1_800_000_000, array $options = [])
    {
        $this->transport = new FakeTransport;
        $this->clock = new FakeClock($now);

        $this->client = new Lidl(new Config(...[
            'storesApiKey' => self::FAKE_STORES_API_KEY,
            ...$options,
            'transport' => $this->transport,
            'clock' => $this->clock,
        ]));
    }

    public function client(): Lidl
    {
        return $this->client;
    }

    /**
     * Queues a JSON response for a path.
     *
     * @param  array<array-key, mixed>|object  $payload
     */
    public function respond(string $path, array|object $payload, int $status = 200): self
    {
        $this->transport->on($path, Response::json($payload, $status));

        return $this;
    }

    /**
     * Queues a leaflet API answer carrying a flyer (see LeafletFactory::flyer()).
     *
     * @param  array<string, mixed>  $flyer
     */
    public function seedLeaflet(array $flyer): self
    {
        return $this->respond(self::LEAFLET_PATH, ['success' => true, 'message' => 'Requested Flyer found.', 'flyer' => $flyer]);
    }

    /**
     * Queues the leaflet API's answer for an unknown folder (HTTP 404, reason not_found).
     */
    public function seedMissingLeaflet(): self
    {
        return $this->respond(self::LEAFLET_PATH, ['success' => false, 'message' => 'There is no data for given filters.'], 404);
    }

    /**
     * Queues a stores API answer carrying raw items (see StoreFactory::item()).
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function seedStores(array $items): self
    {
        return $this->respond(self::STORES_PATH, ['meta' => ['total' => count($items)], 'items' => $items]);
    }

    /**
     * Queues the geocoder's answer for a postal code lookup.
     */
    public function seedGeocode(float $latitude, float $longitude): self
    {
        return $this->respond(self::GEOCODER_PATH, ['response' => ['docs' => [['type' => 'postcode', 'centroide_ll' => 'POINT('.$longitude.' '.$latitude.')']]]]);
    }

    /**
     * Queues an HTML page for the website (category, product or store page; see PageFactory).
     */
    public function seedPage(string $html, int $status = 200): self
    {
        $this->transport->queue(Response::html($html, $status));

        return $this;
    }
}
