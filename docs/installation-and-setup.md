---
title: Installation and setup
weight: 2
---

Requires PHP 8.4+ with `ext-json` and `ext-mbstring`. The package is installed from GitHub:

```bash
composer config repositories.lidl-php vcs https://github.com/nieknijland/lidl-php
composer require nieknijland/lidl-php:^0.1
```

Dependency: `guzzlehttp/guzzle` for HTTP.

## Building a client

```php
use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Lidl;

$lidl = new Lidl(new Config(
    userAgent: 'my-app/1.0 (+https://example.com/contact)',
    requestInterval: 1000,
));
```

| Option | Default | Meaning |
|---|---|---|
| `userAgent` | `lidl-php/0.1.0 (+https://github.com/NiekNijland/lidl-php)` | `User-Agent` of every request. Keep it honest; add a way to contact you |
| `timeout` | `20` | Seconds for a whole request |
| `connectTimeout` | `5` | Seconds to connect |
| `readAttempts` | `2` | Attempts for reads, clamped to 1-3 |
| `requestInterval` | `500` | Minimum milliseconds between two requests of one client (all hosts), 0 disables, at most 60000 |
| `storesApiKey` | `null` | The store API key. When `null` it is discovered from the public site once per client |
| `leafletsBaseUrl` | `https://endpoints.leaflets.schwarz` | Folder service (for tests and proxies); http or https, no credentials, query or fragment |
| `storesBaseUrl` | `https://live.api.schwarz` | Stores gateway |
| `websiteBaseUrl` | `https://www.lidl.nl` | Website pages and key discovery |
| `geocoderBaseUrl` | `https://api.pdok.nl` | PDOK Locatieserver for postal codes |
| `transport` | `GuzzleTransport` | `TransportInterface` |
| `clock` | `SystemClock` | `ClockInterface` (time and sleeping) |
| `geocoder` | `PdokGeocoder` | `GeocoderInterface` |

Invalid values fail at construction with `LidlException` reason `configuration`. The store API key must be 8 to 200 printable characters without spaces.

## The store API key

You normally do not need to do anything: the client finds the key Lidl's own store search page uses and keeps it in memory for the life of the client. If Lidl changes the page and discovery fails, calls that need the key fail with `key_unavailable`; then supply it yourself. See [Data sources](data-sources.md).

```php
new Config(storesApiKey: getenv('LIDL_STORES_API_KEY') ?: null);
```

Keep the key out of source control. The package never writes it anywhere.

## HTTP transport

`GuzzleTransport` wraps any Guzzle client (redirects, HTTP errors and cookies are always disabled, the client handles redirects itself; responses over 8,000,000 bytes are cut off):

```php
use GuzzleHttp\Client;
use NiekNijland\Lidl\Http\GuzzleTransport;

new Config(transport: new GuzzleTransport(new Client(['proxy' => 'http://proxy:3128'])));
```

Implement `TransportInterface::send(Request): Response` for another client (for example PSR-18). It must perform exactly one GET, not follow redirects or retry, return error statuses as responses, and throw `ConnectionException` (without URLs or secrets in the message) when no response arrived, or `ResponseTooLargeException` above the size limit.

## Geocoder

`byPostalCode()` turns a postal code into coordinates with PDOK Locatieserver, an open Dutch government service. Inject your own `GeocoderInterface` (`locate(string $postalCode): Coordinates`) to use another service or a cache. It receives the normalised postal code (`1012JS`).
