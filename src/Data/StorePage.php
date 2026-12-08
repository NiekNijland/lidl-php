<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;

final readonly class StorePage implements JsonSerializable
{
    /**
     * @param  list<string>  $services
     * @param  list<StorePageHours>  $openingHours
     */
    public function __construct(
        public string $url,
        public ?string $name,
        public ?string $street,
        public ?string $city,
        public ?string $region,
        public ?string $postalCode,
        public int|float|null $latitude,
        public int|float|null $longitude,
        public array $services,
        public array $openingHours,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'url' => $this->url,
            'name' => $this->name,
            'street' => $this->street,
            'city' => $this->city,
            'region' => $this->region,
            'postalCode' => $this->postalCode,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'services' => $this->services,
            'openingHours' => $this->openingHours,
        ];
    }
}
