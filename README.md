# Lidl PHP

[![Tests](https://img.shields.io/github/actions/workflow/status/nieknijland/lidl-php/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/nieknijland/lidl-php/actions/workflows/run-tests.yml)

Unofficial, read-only PHP client for Lidl Netherlands (`lidl.nl`): the weekly folder, stores with opening hours, the in-store catalogue pages, product pages and a derived "current offers" list. Framework-agnostic: Guzzle for HTTP behind an injectable transport, injectable clock and geocoder.

This project is unofficial and is not affiliated with, endorsed by or sponsored by Lidl or the Schwarz Group. It reads public, undocumented endpoints that can change or disappear without notice. It is meant for personal, non-commercial use: cache what you fetch, keep the default request spacing and do not hammer the services. Check Lidl's terms of use before you build anything on top of it.

Requires PHP 8.4+ with `ext-json` and `ext-mbstring`.

## Installation

The package is installed from GitHub (it is not published on Packagist):

```bash
composer config repositories.lidl-php vcs https://github.com/nieknijland/lidl-php
composer require nieknijland/lidl-php:^0.1
```

## Quick start

```php
use NiekNijland\Lidl\Lidl;

$lidl = new Lidl;

$folder = $lidl->leaflets()->current();                  // this week's folder
echo $folder->title, ': ', count($folder->pages), " pages\n";

$stores = $lidl->stores()->byPostalCode('1012 JS');      // nearest stores with opening hours
echo $stores[0]->name, ' ', $stores[0]->distanceKm, " km\n";

$page = $lidl->catalogue()->category('/h/groenten-fruit/h10071012');
foreach ($page->items as $item) {
    printf("%s: %.2f EUR\n", $item->title, $item->priceCents / 100);
}

$offers = $lidl->offers()->current();                    // Lidl Plus prices and markdowns from the food categories
```

## What it can do

| Accessor | Methods | Source |
|---|---|---|
| `leaflets()` | `current($date = null)` (the main folder of an ISO week), `get($slug)` | folder service |
| `stores()` | `near($lat, $lon, $radiusKm = 5, $limit = 10)`, `byPostalCode($postalCode, ...)` (geocoded with the open PDOK service), `get($objectNumber)`, `page($path)` (store page details) | stores gateway, store pages |
| `catalogue()` | `category($path)` (the first batch of tiles), `product($path)` (JSON-LD of a product page) | lidl.nl pages |
| `offers()` | `current($categories = Offers::DEFAULT_CATEGORIES)` | derived from the category tiles |

Results are typed read-only objects (`Leaflet`, `Store`, `CategoryPage`, `CatalogueItem`, `Product`, `Offer`, ...) that serialise to JSON in a stable key order. Prices are integer cents.

## Limits you should know

- The catalogue is partial. Lidl serves the first batch of tiles of a category (4 to 75 items); paging, search and sorting are disallowed by `robots.txt` and are not offered. `offers()->current()` is "offers visible in the catalogue", not a complete list. The folder's key words and alt text are the complete textual source of the week's offers.
- The Lidl Plus app (coupons, digital receipts) needs a login and is not supported. There is no search, no nutrition or allergen data, no basket or any other write.
- The store API needs a public key that Lidl embeds in its own website. The client finds it once per client from the public script and keeps it in memory only; you can also pass it as `storesApiKey`. See [Data sources](docs/data-sources.md).

## Safety notes

- Everything is anonymous and read-only. There is no login, no cookie, no write and no way to fetch an arbitrary URL: page paths are checked against fixed patterns that stay inside what `robots.txt` allows.
- The client does not work around blocks. A 403 or a bot challenge fails with `access_denied` and is never retried. Requests are spaced (default 500 ms) and use an honest `User-Agent` that names this package.
- The store API key is never logged, put in an error message, printed by `print_r()`/`var_dump()` or written to disk.
- Run `composer test-live` only deliberately: it makes about 35 real requests.

## Errors

Every failure is a `LidlException` with a `reason` (`Reason` enum), a safe `message`, optional `status` and optional `retryAfter` in seconds:

```php
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;

try {
    $lidl->leaflets()->get('hah-wk01-2099');
} catch (LidlException $e) {
    match ($e->reason) {
        Reason::NotFound => print "No such folder\n",
        Reason::RateLimited => print "Retry in {$e->retryAfter} seconds\n",
        default => print $e->reason->value.': '.$e->getMessage()."\n",
    };
}
```

## Testing your code

`Testing\FakeLidl` wires a real client to a scripted transport and a clock that records sleeps:

```php
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\TileFactory;

$fake = new FakeLidl;
$fake->seedPage(PageFactory::category('Groenten & fruit', [TileFactory::tile(1, 'Avocado', 1.99, lidlPlusPrice: 1.49)]));

$offers = $fake->client()->offers()->current(['/h/groenten-fruit/h10071012']);
```

See [Testing](docs/testing.md).

## Documentation

[Introduction](docs/introduction.md), [Installation and setup](docs/installation-and-setup.md), [Usage](docs/usage.md), [Data sources](docs/data-sources.md), [Resilience](docs/resilience.md), [Testing](docs/testing.md), [Changelog](docs/changelog.md).

## Development

```bash
composer test              # Unit tests
composer test-coverage     # Unit tests with coverage (pcov or xdebug)
composer test-live         # Opt-in live tests (public data only)
composer analyse           # PHPStan level 8 + strict rules
composer format            # Laravel Pint
composer rector            # Rector
composer codestyle         # Rector + Pint + PHPStan
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Security

Please see [SECURITY](SECURITY.md) for how to report vulnerabilities.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
