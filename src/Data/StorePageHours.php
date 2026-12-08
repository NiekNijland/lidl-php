<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;

final readonly class StorePageHours implements JsonSerializable
{
    /**
     * @param  list<string>  $days  Weekday names as the page wrote them.
     */
    public function __construct(
        public array $days,
        public ?string $opens,
        public ?string $closes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['days' => $this->days, 'opens' => $this->opens, 'closes' => $this->closes];
    }
}
