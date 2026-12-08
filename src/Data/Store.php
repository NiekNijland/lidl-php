<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;
use stdClass;

final readonly class Store implements JsonSerializable
{
    /**
     * @param  list<OpeningDay>  $openingDays
     * @param  array<string, list<TimeRange>>|null  $regularHours  Lower-case weekday names in upstream order, "HH:MM" ranges.
     * @param  list<string>  $services
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $type,
        public ?string $street,
        public ?string $houseNumber,
        public ?string $postalCode,
        public ?string $city,
        public ?string $state,
        public int|float|null $latitude,
        public int|float|null $longitude,
        public int|float|null $distanceKm,
        public ?string $status,
        public ?string $timeZone,
        public array $openingDays,
        public ?array $regularHours,
        public ?int $offerRegion,
        public ?string $offerRegionName,
        public array $services,
        public ?string $modifiedAt,
    ) {}

    /**
     * @param  array<string, mixed>  $item
     */
    public static function fromArray(array $item): self
    {
        $address = self::section($item, 'address');
        $hours = self::section($item, 'openingHours');
        $marketing = self::section($item, 'marketingData');
        $general = self::section($item, 'generalOpeningHours');

        $services = [];
        foreach (Json::optionalObjects($marketing['infoIcons'] ?? null) as $icon) {
            if (is_string($icon['name'] ?? null)) {
                $services[] = $icon['name'];
            }
        }

        return new self(
            id: Json::string($item['objectNumber'] ?? null),
            name: Json::string($item['storeName'] ?? null),
            type: Json::optionalString($item['objectType'] ?? null),
            street: Json::optionalString($address['streetName'] ?? null),
            houseNumber: Json::optionalString($address['streetNumber'] ?? null),
            postalCode: Json::optionalString($address['zip'] ?? null),
            city: Json::optionalString($address['city'] ?? null),
            state: Json::optionalString($address['state'] ?? null),
            latitude: Json::optionalNumber($address['latitude'] ?? null),
            longitude: Json::optionalNumber($address['longitude'] ?? null),
            distanceKm: Json::optionalNumber($item['distance'] ?? null),
            status: Json::optionalString(self::section($item, 'status')['name'] ?? null),
            timeZone: Json::optionalString($hours['timeZone'] ?? null),
            openingDays: array_map(OpeningDay::fromArray(...), Json::optionalObjects($hours['items'] ?? null)),
            regularHours: self::regularHours($general['regular'] ?? null),
            offerRegion: Json::optionalInteger($marketing['offerRegion'] ?? null),
            offerRegionName: Json::optionalString($marketing['offerRegionName'] ?? null),
            services: $services,
            modifiedAt: Json::optionalString($item['modifiedAt'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'street' => $this->street,
            'houseNumber' => $this->houseNumber,
            'postalCode' => $this->postalCode,
            'city' => $this->city,
            'state' => $this->state,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'distanceKm' => $this->distanceKm,
            'status' => $this->status,
            'timeZone' => $this->timeZone,
            'openingDays' => $this->openingDays,
            'regularHours' => $this->regularHours === [] ? new stdClass : $this->regularHours,
            'offerRegion' => $this->offerRegion,
            'offerRegionName' => $this->offerRegionName,
            'services' => $this->services,
            'modifiedAt' => $this->modifiedAt,
        ];
    }

    /**
     * @param  array<string, mixed>  $parent
     * @return array<string, mixed>
     */
    private static function section(array $parent, string $key): array
    {
        $value = $parent[$key] ?? null;

        return $value === null ? [] : Json::object($value);
    }

    /**
     * @return array<string, list<TimeRange>>|null
     */
    private static function regularHours(mixed $regular): ?array
    {
        if ($regular === null) {
            return null;
        }

        $days = [];
        foreach (Json::members($regular) as $day => $ranges) {
            $days[(string) $day] = array_map(TimeRange::fromArray(...), Json::objects($ranges));
        }

        return $days;
    }
}
