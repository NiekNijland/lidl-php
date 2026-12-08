<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class OpeningDay implements JsonSerializable
{
    /**
     * @param  list<TimeRange>  $ranges  Local timestamps without offset, as the upstream wrote them.
     */
    public function __construct(
        public ?string $date,
        public ?string $reason,
        public array $ranges,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Json::optionalString($data['date'] ?? null),
            Json::optionalString($data['reason'] ?? null),
            array_map(TimeRange::fromArray(...), Json::optionalObjects($data['timeRanges'] ?? null)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['date' => $this->date, 'reason' => $this->reason, 'ranges' => $this->ranges];
    }
}
