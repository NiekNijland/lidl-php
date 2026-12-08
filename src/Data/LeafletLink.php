<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class LeafletLink implements JsonSerializable
{
    public function __construct(
        public ?string $displayType,
        public ?string $title,
        public ?string $url,
        public ?string $productId,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $details = $data['productDetails'] ?? null;
        $productId = $details === null ? null : Json::object($details)['productId'] ?? null;

        return new self(
            Json::optionalString($data['displayType'] ?? null),
            Json::optionalString($data['title'] ?? null),
            Json::optionalString($data['url'] ?? null),
            is_int($productId) ? (string) $productId : Json::optionalString($productId),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'displayType' => $this->displayType,
            'title' => $this->title,
            'url' => $this->url,
            'productId' => $this->productId,
        ];
    }
}
