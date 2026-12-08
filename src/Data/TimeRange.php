<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class TimeRange implements JsonSerializable
{
    public function __construct(
        public string $from,
        public string $to,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(Json::string($data['from'] ?? null), Json::string($data['to'] ?? null));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['from' => $this->from, 'to' => $this->to];
    }
}
