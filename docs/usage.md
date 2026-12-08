---
title: Usage
weight: 3
---

All methods are read-only and anonymous. Invalid input fails with `invalid_argument` before any request is made.

## Folder (leaflets)

```php
$folder = $lidl->leaflets()->current();                    // the main folder of this ISO week (Europe/Amsterdam)
$folder = $lidl->leaflets()->current('2026-12-24');        // the week of a date
$folder = $lidl->leaflets()->current(new DateTimeImmutable('next week'));
$special = $lidl->leaflets()->get('special-deluxe-kerst-2026');

$folder->slug;                   // hah-wk50-2026
$folder->title;                  // 07/12 - 13/12
$folder->pages[0]->altText;      // complete textual description of the page
$folder->pages[0]->keyWords;
$folder->products;               // linked non-food products (LeafletProduct), in upstream order
$folder->related;                // related folders (RelatedLeaflet)
```

The week slug is `hah-wk<WW>-<YYYY>` (ISO week and ISO year). A week without a published folder is `not_found` ("No folder is published for this week."). Slugs match `^[a-z0-9-]{3,80}$`.

## Stores

```php
$stores = $lidl->stores()->near(52.3676, 4.9041, radiusKm: 5, limit: 10);
$stores = $lidl->stores()->byPostalCode('1012 JS');
$store = $lidl->stores()->get('NL00135');
$page = $lidl->stores()->page('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/');

$store->name;                    // Amsterdam
$store->distanceKm;              // set for searches, null for get()
$store->openingDays[0]->ranges;  // the next days with their time ranges and reason
$store->regularHours;            // monday...sunday, or null
$store->services;                // ['shopNGo', 'lidlPlus', 'bake']
```

Bounds: latitude -90 to 90, longitude -180 to 180, radius 1-50 km, limit 1-250, postal code `^[1-9][0-9]{3} ?[A-Za-z]{2}$`, store object number `^NL[0-9]{5}$`. An unknown store or postal code is `not_found`. Searches and `get()` need the store API key ([Data sources](data-sources.md)); `page()` does not.

## Catalogue

```php
$page = $lidl->catalogue()->category('/h/groenten-fruit/h10071012');

foreach ($page->items as $item) {
    echo $item->title, ' ', $item->priceCents, ' ', $item->lidlPlus?->priceCents ?? '-', "\n";
}

$product = $lidl->catalogue()->product('/p/avocado-ready-to-eat/p11150915');
```

Paths can also be given as full `https://www.lidl.nl/...` URLs. Category paths match `/h/<slug>/h<id>` and product paths `/p/<slug>/p<id>`. Lidl redirects a category with an outdated slug to the current one and answers 404 for an unknown id; the client follows the redirect.

A category page holds only the first batch of tiles (4 to 75 items). Items are de-duplicated by product id, the first tile wins. `inStoreOnly` is false for tiles that can also be ordered online. A tile without a numeric product id, title or price means the page layout changed (`invalid_response`).

## Offers

```php
use NiekNijland\Lidl\Resource\Offers;

$offers = $lidl->offers()->current();                                       // the 14 default food categories
$offers = $lidl->offers()->current(['/h/groenten-fruit/h10071012']);       // 1 to 20 distinct category paths

foreach ($offers as $offer) {
    echo $offer->kind, ' ', $offer->title, ' ', $offer->priceCents, ' (was ', $offer->previousPriceCents, ")\n";
}
```

The categories are fetched one after another, with the request spacing in between. An offer is a Lidl Plus price (`kind` `lidl_plus`, wins over a markdown) or a markdown (`markdown`: a previous price above the current one). The first category wins duplicates. If one category fails the whole call fails.

## JSON

Every result object is `JsonSerializable`; `Support\CanonicalJson::encode($value)` gives the byte-exact form used by `golden/`.
