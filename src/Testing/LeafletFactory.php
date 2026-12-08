<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

/**
 * Builds the `flyer` object of a leaflet API response.
 */
final class LeafletFactory
{
    /**
     * @param  list<array<string, mixed>>  $pages
     * @param  array<string, array<string, mixed>>  $products
     * @return array<string, mixed>
     */
    public static function flyer(string $id = '01a22ca1-5c4c-7877-ac31-70751c493070', string $title = '07/12 - 13/12', array $pages = [], array $products = []): array
    {
        return [
            'id' => $id,
            'name' => 'Folder - Week 50',
            'title' => $title,
            'locale' => 'nl-NL',
            'isActive' => true,
            'status' => 'current',
            'startDate' => '2026-12-03',
            'endDate' => '2026-12-13',
            'offerStartDate' => '2026-12-07',
            'offerEndDate' => '2026-12-13',
            'flyerUrlAbsolute' => 'https://www.lidl.nl/l/folders/hah-wk50-2026/ar/0',
            'pages' => $pages,
            'products' => $products,
            'relatedFlyers' => [],
        ];
    }
}
