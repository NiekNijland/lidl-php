<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Integration;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Data\CatalogueItem;
use NiekNijland\Lidl\Data\Offer;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Lidl;
use NiekNijland\Lidl\Resource\Offers;
use PHPUnit\Framework\TestCase;

/**
 * Opt-in live checks (LIDL_LIVE_TESTS=1). They are anonymous and read-only, run at low volume with the default honest
 * user agent and the default request spacing, and stop on any bot challenge instead of working around it.
 */
final class LiveLidlTest extends TestCase
{
    private const string CATEGORY = '/h/groenten-fruit/h10071012';

    protected function setUp(): void
    {
        if (getenv('LIDL_LIVE_TESTS') !== '1') {
            $this->markTestSkipped('Opt in with LIDL_LIVE_TESTS=1. Live tests only read public Lidl data.');
        }
    }

    protected function tearDown(): void
    {
        sleep(2);
    }

    public function test_live_current_leaflet(): void
    {
        $leaflet = (new Lidl)->leaflets()->current();

        $this->assertMatchesRegularExpression('/^hah-wk[0-9]{2}-[0-9]{4}$/', $leaflet->slug);
        $this->assertNotSame('', $leaflet->id);
        $this->assertNotSame([], $leaflet->pages);
        $this->assertNotSame([], $leaflet->products);
    }

    public function test_live_stores_near_amsterdam_discover_the_key_and_keep_it_for_the_client(): void
    {
        $lidl = new Lidl;

        $stores = $lidl->stores()->near(52.3676, 4.9041, 5, 5);
        $this->assertNotSame([], $stores);
        $this->assertMatchesRegularExpression('/^NL[0-9]{5}$/', $stores[0]->id);
        $this->assertNotSame([], $stores[0]->openingDays);

        $this->assertSame($stores[0]->id, $lidl->stores()->get($stores[0]->id)->id);
    }

    public function test_live_postal_code_lookup(): void
    {
        $stores = (new Lidl)->stores()->byPostalCode('1012 JS', 5, 3);

        $this->assertNotSame([], $stores);
        $this->assertNotNull($stores[0]->distanceKm);
    }

    public function test_live_store_page(): void
    {
        $page = (new Lidl)->stores()->page('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/');

        $this->assertStringContainsString('Hemonylaan', $page->name);
        $this->assertNotSame([], $page->openingHours);
    }

    public function test_live_category_and_product_pages(): void
    {
        $lidl = new Lidl;

        $category = $lidl->catalogue()->category(self::CATEGORY);
        $this->assertNotSame([], $category->items);

        $item = $category->items[0];
        $this->assertInstanceOf(CatalogueItem::class, $item);
        $this->assertNotNull($item->url);

        $path = (string) parse_url($item->url, PHP_URL_PATH);
        $product = $lidl->catalogue()->product($path);
        $this->assertSame($item->id, $product->id);
        $this->assertSame('EUR', $product->currency);
    }

    public function test_a_wrong_slug_is_redirected_and_a_wrong_id_is_not_found(): void
    {
        $lidl = new Lidl;

        $this->assertNotSame([], $lidl->catalogue()->category('/h/verkeerde-slug/h10071012')->items);

        try {
            $lidl->catalogue()->category('/h/groenten-fruit/h99999999');
            $this->fail('Expected not_found.');
        } catch (LidlException $exception) {
            $this->assertSame(Reason::NotFound, $exception->reason);
        }
    }

    public function test_live_offers_from_two_categories(): void
    {
        $offers = (new Lidl)->offers()->current([self::CATEGORY, '/h/kaas-zuivel-eieren/h10095761']);

        $this->assertNotSame([], $offers);
        foreach ($offers as $offer) {
            $this->assertInstanceOf(Offer::class, $offer);
            $this->assertContains($offer->kind, [Offer::KIND_LIDL_PLUS, Offer::KIND_MARKDOWN]);
            $this->assertGreaterThan(0, $offer->priceCents);
        }
    }

    public function test_live_default_categories_all_resolve(): void
    {
        $lidl = new Lidl(new Config(requestInterval: 1000));

        $offers = $lidl->offers()->current(Offers::DEFAULT_CATEGORIES);

        $this->assertIsList($offers);
    }
}
