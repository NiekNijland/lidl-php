---
title: Testing
weight: 6
---

## In your application

`Testing\FakeLidl` builds a real `Lidl` wired to a scripted transport and a clock that records sleeps, so your code runs through the real validation, store key handling and resilience layers without network or sleeping:

```php
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\LeafletFactory;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\StoreFactory;
use NiekNijland\Lidl\Testing\TileFactory;

$fake = new FakeLidl;                                           // uses the fake store key test-key-000000000000000000000000

$fake->seedLeaflet(LeafletFactory::flyer(title: '07/12 - 13/12'));
$fake->seedMissingLeaflet();                                    // the next folder request is not_found
$fake->seedStores([StoreFactory::item('NL00135', 'Amsterdam')]);
$fake->seedGeocode(52.3729, 4.8941);                            // postal code lookup
$fake->seedPage(PageFactory::category('Groenten & fruit', [TileFactory::tile(1, 'Avocado', 1.99, lidlPlusPrice: 1.49)]));
$fake->seedPage(PageFactory::product(11150915, 'Avocado ready to eat'));
$fake->seedPage(PageFactory::store());
$fake->transport->on('/v4/flyer', new ConnectionException, Response::json(['success' => true]));

$client = $fake->client();
// ... exercise your code with $client ...

$fake->transport->requests();   // recorded Request objects (method, url, headers)
$fake->clock->sleeps();         // exact sleep durations in milliseconds, nothing is slept
```

Pages are answered in the order they are seeded; JSON routes by path. A request without a scripted response throws `LogicException` instead of reaching the network. `new FakeLidl(options: [...])` takes the `Config` named arguments (for example `requestInterval: 0` or `storesApiKey: null` to exercise key discovery).

`FakeTransport` and `FakeClock` are also usable on their own: pass them as `Config(transport: ..., clock: ...)`.

## This package's tests

```bash
composer test            # Unit suite: no network
composer test-coverage   # needs pcov or xdebug; CI enforces at least 85%
composer test-live       # opt-in live tests
```

The suite covers the transport and its resilience rules (exact sleep sequences, request spacing, long `Retry-After` returned not slept, challenges and 403 never retried, size limit), store key discovery and rediscovery, the store key never appearing in errors or debug output, every resource (leaflets, stores, catalogue, offers), the path guards, the geocoder, configuration, the fakes and the golden files.

### Fixtures

`tests/Fixtures/` holds real public captures of December 2026 (folder, stores, category pages, product pages, a store page, a PDOK answer and the error bodies). They are not edited or re-recorded; the unit tests map them through the real client.

### Golden files

`golden/` contains canonical JSON produced from the fixtures through the real client: `leaflet.json`, `stores-near.json`, `store.json`, `store-page.json`, `category-groenten-fruit.json`, `category-kaas-zuivel-eieren.json`, `category-nonfood.json`, `product-food.json`, `product-nonfood.json`, `offers.json` and `geocode.json`. Keys are camelCase in declaration order, 2-space indent, UTF-8 with unescaped slashes and unicode, numbers keep their upstream form, trailing newline. `GoldenTest` asserts that the implementation reproduces them byte for byte. The other ports produce the same files; regenerate with `composer golden` only for an intended change.

### Live tests

Live tests are opt-in and never run by default:

```bash
LIDL_LIVE_TESTS=1 vendor/bin/phpunit --testsuite=Live      # or: composer test-live
```

They are anonymous and read-only, use the default honest `User-Agent` and request spacing with extra pauses, and make about 35 requests: the current folder, stores near Amsterdam (including key discovery), a postal code lookup, a store page, a category and one of its products, a redirected category slug and an unknown id, offers from two categories, and all default categories. No credentials are read from the repository or the environment. If Lidl blocks a request, stop and do not retry.
