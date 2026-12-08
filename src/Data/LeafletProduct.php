<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;

final readonly class LeafletProduct implements JsonSerializable
{
    public function __construct(
        public string $id,
        public string $productId,
        public string $title,
        public ?string $brand,
        public ?int $priceCents,
        public string $currency,
        public ?string $url,
        public ?string $category,
        public ?string $imageUrl,
        public ?string $description,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(string $id, array $data): self
    {
        $productId = $data['productId'] ?? null;

        if (is_int($productId)) {
            $productId = (string) $productId;
        }

        if (! is_string($productId) || $productId === '') {
            throw LidlException::malformed();
        }

        return new self(
            $id,
            $productId,
            Json::string($data['title'] ?? null),
            Json::optionalString($data['brand'] ?? null),
            Text::cents($data['price'] ?? null),
            Json::optionalString($data['currencyText'] ?? null) ?? 'EUR',
            Text::absoluteUrl($data['canonicalUrl'] ?? null),
            Json::optionalString($data['categoryPrimary'] ?? null),
            Json::optionalString($data['image'] ?? null),
            Text::clean(Json::optionalString($data['description'] ?? null)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'productId' => $this->productId,
            'title' => $this->title,
            'brand' => $this->brand,
            'priceCents' => $this->priceCents,
            'currency' => $this->currency,
            'url' => $this->url,
            'category' => $this->category,
            'imageUrl' => $this->imageUrl,
            'description' => $this->description,
        ];
    }
}
