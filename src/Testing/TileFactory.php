<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

/**
 * Builds raw catalogue tiles (the JSON of one `data-grid-data` attribute) in the shape lidl.nl serves them.
 */
final class TileFactory
{
    /**
     * @param  float|null  $lidlPlusPrice  Adds a Lidl Plus entry with this price.
     * @param  float|null  $oldPrice  Adds a markdown: the previous price and its percentage.
     * @param  array<string, mixed>  $overrides  Top-level tile keys that replace the defaults.
     * @return array<string, mixed>
     */
    public static function tile(
        int $id,
        string $title = 'Avocado ready to eat',
        float $price = 1.99,
        ?float $lidlPlusPrice = null,
        ?float $oldPrice = null,
        string $highlight = '-35%',
        bool $online = false,
        array $overrides = [],
    ): array {
        $priceBlock = ['currencyCode' => 'EUR', 'price' => $price, 'packaging' => ['text' => '2 Stk.']];

        if ($oldPrice !== null) {
            $priceBlock['oldPrice'] = $oldPrice;
            $priceBlock['discount'] = [
                'deletedPrice' => $oldPrice,
                'percentageDiscount' => (int) round((1 - $price / $oldPrice) * 100),
                'showPercentage' => true,
            ];
        }

        $tile = [
            'productId' => $id,
            'erpNumber' => (string) $id,
            'fullTitle' => $title,
            'canonicalUrl' => '/p/'.self::slug($title).'/p'.$id,
            'category' => 'Food',
            'online' => $online,
            'price' => $priceBlock,
            'lidlPlus' => $lidlPlusPrice === null ? [] : [[
                'price' => ['price' => $lidlPlusPrice, 'packaging' => ['text' => '2 Stk.']],
                'lidlPlusText' => 'met Lidl Plus',
                'highlightText' => $highlight,
            ]],
            'keyfacts' => ['title' => $title, 'wonCategoryPrimary' => 'Werelden van nood/Eten en dichtbij voedsel/Groenten & fruit/Fruit'],
            'image' => 'https://www.lidl.nl/assets/gcp'.$id.'.png',
            'regionsPrices' => $lidlPlusPrice === null ? [] : ['1' => ['currentLidlPlusPrice' => ['price' => [
                'price' => $lidlPlusPrice,
                'startDate' => '2026-12-02T23:00Z',
                'endDate' => '2026-12-13T22:59:59Z',
            ]]]],
        ];

        return [...$tile, ...$overrides];
    }

    private static function slug(string $title): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($title)), '-');
    }
}
