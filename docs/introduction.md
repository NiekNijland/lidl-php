---
title: Introduction
weight: 1
---

Unofficial, read-only PHP client for Lidl Netherlands (`lidl.nl`). It is not affiliated with Lidl or the Schwarz Group.

- Reads the weekly folder (pages with alt text and key words, linked non-food products, related folders), stores with opening hours (nearby search, postal code search, one store, store page details), in-store catalogue category pages and product pages.
- Derives a "current offers" list (Lidl Plus prices and markdowns) from the category tiles. It is what the catalogue shows, not a complete list ([Data sources](data-sources.md)).
- Stays anonymous and read-only: no login, no writes, no search, no paging, no arbitrary URL fetch. Page paths are validated against fixed patterns that stay inside what `robots.txt` allows.
- Retries reads in a bounded way, spaces requests, and reports a block or bot challenge instead of working around it ([Resilience](resilience.md)).
- Pluggable HTTP transport, clock and geocoder, so tests never need the network ([Testing](testing.md)).

```php
use NiekNijland\Lidl\Lidl;

$lidl = new Lidl;
echo $lidl->leaflets()->current()->title;
```

This is the PHP member of a family of packages that share one behaviour (the Lidl spec). Field names, error reasons, validation bounds and the `golden/` files are identical; idioms differ.

## Idioms and deviations from the shared specification

| Specification | PHP |
|---|---|
| `Transport`, clock, geocoder | `TransportInterface`, `ClockInterface`, `GeocoderInterface` (the `*Interface` suffix of the house style) |
| Error `reason` string | `LidlException::$reason` is the `Reason` enum; `$reason->value` is the snake_case string |
| `invalid_argument` | `LidlException` with `Reason::InvalidArgument`, not PHP's `InvalidArgumentException` |
| Config names in snake_case | Named constructor arguments in camelCase: `userAgent`, `timeout`, `connectTimeout`, `readAttempts`, `requestInterval`, `storesApiKey`, `leafletsBaseUrl`, `storesBaseUrl`, `websiteBaseUrl`, `geocoderBaseUrl` |
| Prices | Integer cents (`priceCents`) |
| Date arguments | `DateTimeInterface` or a `YYYY-MM-DD` string |

## Not supported on purpose

Lidl Plus (coupons, digital receipts), login of any kind, search, paging and sorting of the catalogue, nutrition and allergen data, any write, and any endpoint that is not listed in [Usage](usage.md).
