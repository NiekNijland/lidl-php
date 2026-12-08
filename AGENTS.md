# AGENTS.md

Unofficial, anonymous, read-only PHP client for Lidl Netherlands (`lidl.nl`, the leaflet service, the stores gateway). Framework-agnostic. PHP 8.4+, PSR-4 autoloading, PHPStan level 8 plus strict-rules, Laravel Pint formatting, Rector. No login, no writes, no search, no paging, no arbitrary URL fetch.

The package is the reference implementation of the cross-language Lidl spec (`ah-mcp/docs/lidl-spec.md`, including its Clarifications section). Behaviour, wire details, error reasons and `golden/` must stay identical across ports; idioms differ.

## Build & Run Commands

```bash
composer install
composer test              # Unit suite (default, no network)
composer test-coverage     # Unit suite with coverage (needs pcov or xdebug); the gate is 85%
composer test-live         # Opt-in live tests (sets LIDL_LIVE_TESTS=1), about 35 anonymous reads
composer golden            # Regenerate golden/*.json from the fixtures (intended changes only)
composer format            # Pint
composer analyse           # PHPStan level 8 + strict rules, src/ only
composer rector            # Rector (deadCode, codeQuality, typeDeclarations)
composer codestyle         # Rector + Pint + PHPStan
composer validate --strict
vendor/bin/phpunit tests/Unit/Resource/StoresTest.php --filter test_near
```

## Project Structure

```
src/
  Lidl.php                  # Client: leaflets(), stores(), catalogue(), offers()
  Config.php                # Options and injectables; invalid values fail with reason `configuration`
  Data/                     # Typed read-only values (Leaflet, Store, CategoryPage, CatalogueItem, Product, Offer, ...), all JsonSerializable
  Exception/                # LidlException (the only error type) and the Reason enum
  Geocoding/                # GeocoderInterface, PdokGeocoder
  Http/                     # TransportInterface, GuzzleTransport, HttpClient (spacing, retries, status mapping, challenges, page redirects), StoreKey, RetryAfter
  Resource/                 # Leaflets, Stores, Catalogue, Offers
  Support/                  # ClockInterface, SystemClock, Json, CanonicalJson, Html, Text, Input (validation, path guards)
  Testing/                  # FakeLidl, FakeTransport, FakeClock, factories (shipped with the package)
tests/
  Fixtures/                 # Real public captures of 2026-12 (never edit or re-record)
  GoldenCases.php           # Produces the golden files through the real client; used by GoldenTest and scripts/generate-golden.php
  Unit/                     # Mirrors src/
  Integration/              # Live tests (opt-in)
golden/                     # Canonical JSON shared byte-for-byte with the other ports
docs/                       # introduction, installation-and-setup, usage, data-sources, resilience, testing, changelog
```

## Code Style Guidelines

- Every PHP file starts with `<?php`, a blank line and `declare(strict_types=1);`.
- Root namespace `NiekNijland\Lidl\`, tests `NiekNijland\Lidl\Tests\`. All classes imported with `use`, no inline FQCNs, no aliasing.
- Pint laravel preset: `'a'.$b` concatenation without spaces, `new Foo` without parentheses when there are no arguments, trailing commas, `static fn` for arrow functions that do not use `$this`.
- Native types everywhere; docblocks only for array shapes, generics and `@throws` on interfaces. `readonly` classes for value objects, `final` classes unless an extension point is intended. Interfaces end in `Interface`.
- Only `public` and `private`; no `protected`.
- No suppressions (`@phpstan-ignore`, baseline) without a reason in the same line. No em-dashes anywhere.

## Error Handling

- One error type: `LidlException` with `reason` (`Reason` enum), `message`, optional `status` and optional `retryAfter` (seconds). Invalid caller input is `Reason::InvalidArgument`, raised before any I/O.
- HTTP mapping: 403 `access_denied`, 404 `not_found`, 429 `rate_limited`, other non-2xx `upstream`, 3xx from an API `redirect`. A 401 from the stores gateway is `authentication` (supplied key) or leads to one rediscovery and then `key_unavailable`.
- Messages never contain response bodies, headers, the store key or URLs with secrets, and no previous exception is chained (Guzzle exceptions embed the request). Keep it that way.
- Malformed upstream data is `invalid_response`, never a partial result.

## Resilience Rules (do not weaken)

- Reads: up to `readAttempts` (default 2, clamped 1-3). Connection errors retry after `250ms x attempt`; 429/5xx retry only when `Retry-After` is absent or at most 2 seconds, sleeping `Retry-After` (default 1 second). Longer values are returned in the error and never slept.
- 403 and bot challenges are never retried and never worked around.
- `requestInterval` (default 500 ms, 0 disables) spaces all requests of one client, measured from the end of the previous exchange.
- Time goes through `ClockInterface`; tests use `Testing\FakeClock` and assert exact sleep sequences. Never call `sleep()` directly.
- API redirects are not followed. Page redirects are followed at most twice, only to a path on the configured website origin that matches the same guard pattern.

## Wire Details

- Page paths are validated against fixed patterns before any request: categories `^/h/[a-z0-9-]{1,100}/h[0-9]{5,10}$`, products `^/p/[a-z0-9-]{1,150}/p[0-9]{6,12}$`, store pages `^/s/nl-NL/winkel/[a-z0-9-]{1,80}/[a-z0-9-]{1,80}/?$`. No query strings, no `/user-api/`, no search or paging. This is what keeps the client within `robots.txt`.
- The store API key is discovered from the public store search script, cached in memory only and sent as `x-apikey` to the stores gateway and nowhere else. Never write a real key into code, tests, fixtures, docs or logs; tests use `test-key-000000000000000000000000`.
- `Offers::DEFAULT_CATEGORIES` holds canonical category paths verified live on 2026-12-08.

## Serialisation

- `Support\CanonicalJson` is the format of `golden/`: 2-space indent, unescaped slashes and unicode (also U+2028/U+2029), floats keep their zero fraction, trailing newline. Keys are camelCase in declaration order; numbers keep their upstream form.

## Test Conventions

- Extend `PHPUnit\Framework\TestCase`; `test_snake_case` method names; prefer `assertSame`.
- Use `Testing\FakeLidl` and the `LidlAssertions` trait (`assertLidlError(Reason, callable)`); no Mockery.
- Never run live tests in the default suite. They need `LIDL_LIVE_TESTS=1`, are anonymous and read-only, and stop on any bot challenge.
- Fixtures in `tests/Fixtures/` are real public captures. Do not edit or re-record them.

## CI

- **Code Style**: Rector -> Pint -> PHPStan (auto-commits formatting fixes).
- **Tests**: PHPUnit unit suite on PHP 8.4 and 8.5, prefer-lowest and prefer-stable, plus the 85% coverage gate.
- **Live Tests**: manual only, public data only.
- **Release**: a `v*` tag creates a GitHub Release from the matching `CHANGELOG.md` section.
