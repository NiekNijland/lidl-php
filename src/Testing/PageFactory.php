<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

/**
 * Builds the small HTML documents the client reads: category pages, product pages and store pages.
 */
final class PageFactory
{
    /**
     * A category page with one `data-grid-data` tile per entry (see TileFactory::tile()).
     *
     * @param  list<array<string, mixed>>  $tiles
     */
    public static function category(string $title, array $tiles): string
    {
        $items = '';
        foreach ($tiles as $tile) {
            $items .= '<li><div data-grid-data="'.htmlspecialchars(json_encode($tile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES | ENT_HTML5).'"></div></li>';
        }

        $escaped = htmlspecialchars($title, ENT_QUOTES | ENT_HTML5);

        return '<!DOCTYPE html><html><head><title>'.$escaped.'</title></head><body><h1>'.$escaped.'</h1><ol>'.$items.'</ol></body></html>';
    }

    /**
     * A page carrying one JSON-LD script.
     *
     * @param  array<string, mixed>  $jsonLd
     */
    public static function withJsonLd(array $jsonLd, string $title = 'Lidl'): string
    {
        return '<!DOCTYPE html><html><head><title>'.htmlspecialchars($title, ENT_QUOTES | ENT_HTML5).'</title><script type="application/ld+json">'
            .json_encode($jsonLd, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            .'</script></head><body></body></html>';
    }

    /**
     * A product page with a schema.org Product.
     */
    public static function product(int $sku = 11150915, string $name = 'Avocado ready to eat', float $price = 1.99, string $availability = 'InStoreOnly'): string
    {
        return self::withJsonLd([
            '@type' => 'Product',
            'sku' => (string) $sku,
            'name' => $name,
            'image' => ['https://www.lidl.nl/assets/gcp'.$sku.'.png'],
            'offers' => [['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'EUR', 'availability' => $availability]],
        ], $name.' | Lidl');
    }

    /**
     * A store page with a schema.org GroceryStore.
     */
    public static function store(string $name = 'Lidl - Amsterdam, Hemonylaan 25A'): string
    {
        return self::withJsonLd([
            '@type' => 'GroceryStore',
            'name' => $name,
            'address' => ['streetAddress' => 'Hemonylaan 25A', 'addressLocality' => 'Amsterdam', 'addressRegion' => 'Provincie Noord-Holland', 'postalCode' => '1074 BJ'],
            'geo' => ['latitude' => 52.35791, 'longitude' => 4.90147],
            'openingHoursSpecification' => [['dayOfWeek' => ['Monday', 'Tuesday'], 'opens' => '08:00', 'closes' => '22:00']],
        ], $name);
    }
}
