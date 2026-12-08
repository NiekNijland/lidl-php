<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;

final readonly class Coordinates implements JsonSerializable
{
    public function __construct(
        public float $latitude,
        public float $longitude,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['latitude' => $this->latitude, 'longitude' => $this->longitude];
    }
}
