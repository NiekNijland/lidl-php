<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;

final readonly class CategoryPage implements JsonSerializable
{
    /**
     * @param  list<CatalogueItem>  $items  The first batch of tiles only, in document order, without duplicates.
     */
    public function __construct(
        public string $url,
        public ?string $title,
        public array $items,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return ['url' => $this->url, 'title' => $this->title, 'items' => $this->items];
    }
}
