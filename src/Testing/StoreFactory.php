<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

/**
 * Builds raw store API items.
 */
final class StoreFactory
{
    /**
     * @return array<string, mixed>
     */
    public static function item(string $objectNumber = 'NL00135', string $name = 'Amsterdam', float $latitude = 52.35791, float $longitude = 4.90147, ?float $distance = 1.1): array
    {
        return [
            'objectNumber' => $objectNumber,
            'objectType' => 'STORE',
            'storeName' => $name,
            'distance' => $distance,
            'address' => ['streetName' => 'Hemonylaan', 'streetNumber' => '25A', 'city' => $name, 'zip' => '1074 BJ', 'state' => 'Noord-Holland', 'longitude' => $longitude, 'latitude' => $latitude],
            'status' => ['name' => 'open', 'from' => null, 'to' => null],
            'openingHours' => ['timeZone' => 'Europe/Amsterdam', 'items' => [
                ['date' => '2026-12-08', 'timeRanges' => [['from' => '2026-12-08T08:00:00', 'to' => '2026-12-08T22:00:00']], 'reason' => 'REGULAR'],
            ]],
            'generalOpeningHours' => ['timezone' => 'Europe/Amsterdam', 'regular' => ['monday' => [['from' => '08:00', 'to' => '22:00']]], 'special' => []],
            'marketingData' => ['offerRegion' => 4, 'offerRegionName' => '4 - Almere', 'infoIcons' => [['id' => 10, 'name' => 'lidlPlus', 'category' => 'service']]],
            'modifiedAt' => '2026-12-06T03:12:51Z',
        ];
    }
}
