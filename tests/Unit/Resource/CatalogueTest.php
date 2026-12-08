<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Resource;

use NiekNijland\Lidl\Data\CatalogueItem;
use NiekNijland\Lidl\Data\CategoryPage;
use NiekNijland\Lidl\Data\Product;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\TileFactory;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogueTest extends TestCase
{
    use LidlAssertions;

    private const string CATEGORY = '/h/groenten-fruit/h10071012';

    private const string PRODUCT = '/p/avocado-ready-to-eat/p11150915';

    public function test_a_category_page_maps_its_tiles_in_page_order(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('Groenten & fruit', [
            TileFactory::tile(1, 'Een', 1.0),
            TileFactory::tile(2, 'Twee', 2.0, 1.5),
            TileFactory::tile(3, 'Drie', 3.0, null, 4.0),
        ]));

        $page = $fake->client()->catalogue()->category(self::CATEGORY);

        $this->assertSame('https://www.lidl.nl/h/groenten-fruit/h10071012', $page->url);
        $this->assertSame('Groenten & fruit', $page->title);
        $this->assertSame([1, 2, 3], array_map(static fn (CatalogueItem $item): int => $item->id, $page->items));
        $this->assertSame(100, $page->items[0]->priceCents);
        $this->assertNull($page->items[0]->lidlPlus);
        $this->assertSame(150, $page->items[1]->lidlPlus?->priceCents);
        $this->assertSame('met Lidl Plus', $page->items[1]->lidlPlus->label);
        $this->assertSame('2026-12-02T23:00Z', $page->items[1]->lidlPlus->validFrom);
        $this->assertSame(400, $page->items[2]->previousPriceCents);
        $this->assertSame(25, $page->items[2]->discountPercent);
        $this->assertTrue($page->items[0]->inStoreOnly);
        $this->assertSame('2 Stk.', $page->items[0]->packaging);
        $this->assertSame('https://www.lidl.nl/p/een/p1', $page->items[0]->url);
        $this->assertSame('https://www.lidl.nl/assets/gcp1.png', $page->items[0]->imageUrl);
        $this->assertSame('https://www.lidl.nl/h/groenten-fruit/h10071012', $fake->transport->urls()[0]);
    }

    public function test_the_real_category_fixture_maps(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(GoldenCases::htmlResponse('category-groenten-fruit.html'));

        $page = $fake->client()->catalogue()->category(self::CATEGORY);

        $this->assertNotSame([], $page->items);
        $this->assertSame(count($page->items), count(array_unique(array_map(static fn (CatalogueItem $item): int => $item->id, $page->items))));
    }

    public function test_full_urls_are_accepted_and_duplicates_keep_the_first_tile(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('X', [TileFactory::tile(5, 'Eerste', 1.0), TileFactory::tile(5, 'Tweede', 2.0)]));

        $page = $fake->client()->catalogue()->category('https://www.lidl.nl'.self::CATEGORY);

        $this->assertCount(1, $page->items);
        $this->assertSame('Eerste', $page->items[0]->title);
    }

    public function test_tile_variants(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('X', [
            TileFactory::tile(1, 'Online', 1.0, null, null, '', true, ['fullTitle' => null, 'title' => 'Short title']),
            TileFactory::tile(2, 'Numeric strings', 1.0, null, null, '', false, ['productId' => '2', 'price' => ['price' => '2.49']]),
            TileFactory::tile(3, 'No extras', 1.0, null, null, '', false, ['canonicalUrl' => 'javascript:x', 'image' => 'http://x', 'imageList' => [5, 'https://www.lidl.nl/a.png'], 'keyfacts' => 'x', 'category' => 5]),
            TileFactory::tile(4, 'Plus without price', 1.0, null, null, '', false, ['lidlPlus' => [['highlightText' => '-10%']]]),
            TileFactory::tile(5, 'Regions', 1.0, 0.9, null, '', false, ['regionsPrices' => [
                'abc' => ['currentLidlPlusPrice' => ['price' => ['startDate' => 'wrong']]],
                '3' => ['currentLidlPlusPrice' => ['price' => ['startDate' => 'three', 'endDate' => 'three-end']]],
                '2' => ['currentLidlPlusPrice' => ['price' => ['startDate' => 'two', 'endDate' => 'two-end']]],
            ]]),
            TileFactory::tile(6, 'Empty regions', 1.0, 0.9, null, '', false, ['regionsPrices' => ['x' => 1]]),
            TileFactory::tile(7, 'Plus as list item', 1.0, 0.9, null, '', false, ['lidlPlus' => ['nope']]),
            TileFactory::tile(8, 'Discount only', 1.0, null, null, '', false, ['price' => ['price' => 1.0, 'discount' => ['deletedPrice' => 1.5, 'percentageDiscount' => '33']]]),
        ]));

        $items = $fake->client()->catalogue()->category(self::CATEGORY)->items;

        $this->assertSame('Short title', $items[0]->title);
        $this->assertFalse($items[0]->inStoreOnly);
        $this->assertSame(249, $items[1]->priceCents);
        $this->assertNull($items[1]->packaging);
        $this->assertNull($items[2]->url);
        $this->assertNull($items[2]->category);
        $this->assertNull($items[2]->categoryPath);
        $this->assertSame('https://www.lidl.nl/a.png', $items[2]->imageUrl);
        $this->assertNull($items[3]->lidlPlus);
        $this->assertSame('two', $items[4]->lidlPlus?->validFrom);
        $this->assertSame('two-end', $items[4]->lidlPlus->validUntil);
        $this->assertNull($items[5]->lidlPlus?->validFrom);
        $this->assertNull($items[6]->lidlPlus);
        $this->assertSame(150, $items[7]->previousPriceCents);
        $this->assertSame(33, $items[7]->discountPercent);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function brokenTiles(): iterable
    {
        yield 'no product id' => [['productId' => null]];
        yield 'product id zero' => [['productId' => 0]];
        yield 'product id text' => [['productId' => 'abc']];
        yield 'no title' => [['fullTitle' => null, 'title' => null]];
        yield 'title is a number' => [['fullTitle' => 5]];
        yield 'no price' => [['price' => []]];
        yield 'price is a list' => [['price' => [1]]];
        yield 'price is text' => [['price' => ['price' => 'gratis']]];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('brokenTiles')]
    public function test_a_broken_tile_means_the_layout_changed(array $overrides): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('X', [TileFactory::tile(1), TileFactory::tile(2, overrides: $overrides)]));

        $error = $this->assertLidlError(Reason::InvalidResponse, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $this->assertSame('The Lidl page layout changed.', $error->getMessage());
    }

    public function test_tiles_that_are_not_json_objects_mean_the_layout_changed(): void
    {
        foreach (['not json', '5', '"text"', 'null', '[1,2]'] as $data) {
            $fake = new FakeLidl;
            $fake->seedPage('<title>x</title><div data-grid-data="'.htmlspecialchars($data, ENT_QUOTES).'"></div>');

            $this->assertLidlError(Reason::InvalidResponse, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));
        }
    }

    public function test_a_page_without_tiles_is_an_empty_category_with_no_title(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage('<html><body>no tiles</body></html>');

        $page = $fake->client()->catalogue()->category(self::CATEGORY);

        $this->assertSame([], $page->items);
        $this->assertNull($page->title);
    }

    public function test_hostile_paths_fail_before_any_io(): void
    {
        $fake = new FakeLidl;

        foreach (['', '/h/x/h1', '/h/groenten-fruit/h10071012?page=2', '/h/groenten-fruit/h10071012/', '/h/../h10071012', '/p/avocado/p11150915', 'https://evil.example/h/groenten-fruit/h10071012', '//evil.example/h/a/h12345', "/h/a/h12345\n", '/h/groenten-fruit/h10071012#x'] as $path) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): CategoryPage => $fake->client()->catalogue()->category($path));
        }

        foreach (['', '/p/x/p1', '/p/avocado/p11150915?x=1', '/h/groenten-fruit/h10071012', 'https://www.lidl.nl/p/../p11150915'] as $path) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): Product => $fake->client()->catalogue()->product($path));
        }

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_a_missing_page_is_not_found(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage('<title>Niet gevonden</title>', 404);

        $error = $this->assertLidlError(Reason::NotFound, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $this->assertSame('Page not found.', $error->getMessage());
        $this->assertSame(404, $error->status);
    }

    public function test_a_product_page_maps_the_json_ld(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(GoldenCases::htmlResponse('product-food-11150915.html'));

        $product = $fake->client()->catalogue()->product(self::PRODUCT);

        $this->assertSame(11150915, $product->id);
        $this->assertSame('EUR', $product->currency);
        $this->assertNotSame([], $product->imageUrls);
        $this->assertSame('https://www.lidl.nl/p/avocado-ready-to-eat/p11150915', $fake->transport->urls()[0]);
    }

    public function test_product_variants(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::withJsonLd([
            '@type' => 'Product',
            'sku' => 100042,
            'name' => 'Blender mixer',
            'brand' => ['name' => 'Silvercrest'],
            'gtin13' => ['4056489000000'],
            'image' => 'https://www.lidl.nl/a.png',
            'description' => "  Krachtig \n  en stil ",
            'url' => 'https://www.lidl.nl/p/blender/p100042',
            'offers' => ['price' => '19.99', 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock'],
            'aggregateRating' => ['ratingValue' => 4.5, 'ratingCount' => '12'],
        ]));
        $fake->seedPage(PageFactory::withJsonLd([
            '@type' => 'Product',
            'sku' => '100043',
            'name' => 'Kaal',
            'gtin' => '123',
            'gtin13' => '4056489111111',
            'image' => ['http://insecure', 7],
            'offers' => 'none',
            'url' => 'javascript:x',
        ]));
        $fake->seedPage(PageFactory::withJsonLd(['@type' => 'Product', 'sku' => '100044', 'name' => 'Alleen gtin', 'gtin' => '99', 'brand' => 'x', 'aggregateRating' => [['ratingValue' => 5]]]));

        $first = $fake->client()->catalogue()->product('/p/blender/p100042');
        $second = $fake->client()->catalogue()->product('/p/kaal/p100043');
        $third = $fake->client()->catalogue()->product('/p/alleen-gtin/p100044');

        $this->assertSame(100042, $first->id);
        $this->assertSame('Blender mixer', $first->title);
        $this->assertSame('Silvercrest', $first->brand);
        $this->assertSame('4056489000000', $first->gtin);
        $this->assertSame(1999, $first->priceCents);
        $this->assertSame('InStock', $first->availability);
        $this->assertFalse($first->inStoreOnly);
        $this->assertSame(['https://www.lidl.nl/a.png'], $first->imageUrls);
        $this->assertSame(4.5, $first->ratingValue);
        $this->assertSame(12, $first->ratingCount);
        $this->assertSame('Krachtig en stil', $first->description);
        $this->assertSame('https://www.lidl.nl/p/blender/p100042', $first->url);

        $this->assertSame('4056489111111', $second->gtin);
        $this->assertNull($second->priceCents);
        $this->assertSame('EUR', $second->currency);
        $this->assertNull($second->availability);
        $this->assertSame([], $second->imageUrls);
        $this->assertSame('https://www.lidl.nl/p/kaal/p100043', $second->url);

        $this->assertSame('99', $third->gtin);
        $this->assertNull($third->brand);
        $this->assertSame(5, $third->ratingValue);
    }

    public function test_a_product_page_without_a_usable_product_means_the_layout_changed(): void
    {
        $bodies = [
            '<title>x</title>',
            PageFactory::withJsonLd(['@type' => 'Organization']),
            PageFactory::withJsonLd(['@type' => 'Product', 'name' => 'No sku']),
            PageFactory::withJsonLd(['@type' => 'Product', 'sku' => '0', 'name' => 'Zero']),
            PageFactory::withJsonLd(['@type' => 'Product', 'sku' => '5']),
        ];

        foreach ($bodies as $body) {
            $fake = new FakeLidl;
            $fake->seedPage($body);

            $this->assertLidlError(Reason::InvalidResponse, static fn (): Product => $fake->client()->catalogue()->product(self::PRODUCT));
        }
    }

    public function test_a_wrong_content_type_or_challenge_page_is_access_denied(): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        $fake->transport->queue(new Response(200, '{}', ['content-type' => 'application/json']));
        $this->assertLidlError(Reason::AccessDenied, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $fake->transport->queue(Response::html('<html><title>Just a moment...</title></html>'));
        $this->assertLidlError(Reason::AccessDenied, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));
    }
}
