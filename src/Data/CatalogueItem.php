<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;
use stdClass;

final readonly class CatalogueItem implements JsonSerializable
{
    public function __construct(
        public int $id,
        public string $title,
        public ?string $url,
        public ?string $category,
        public ?string $categoryPath,
        public bool $inStoreOnly,
        public int $priceCents,
        public ?int $previousPriceCents,
        public ?int $discountPercent,
        public ?string $packaging,
        public ?string $unitPriceText,
        public ?string $priceValidFrom,
        public ?string $priceValidUntil,
        public ?LidlPlusPrice $lidlPlus,
        public ?string $imageUrl,
    ) {}

    /**
     * Maps one `data-grid-data` tile. A tile without a numeric productId, title or price means the layout changed.
     *
     * @param  array<string, mixed>  $tile
     */
    public static function fromTile(array $tile): self
    {
        $id = self::productId($tile['productId'] ?? null);
        $title = $tile['fullTitle'] ?? $tile['title'] ?? null;
        $price = self::section($tile['price'] ?? null);
        $priceCents = Text::cents($price['price'] ?? null);
        $discount = self::section($price['discount'] ?? null);

        if ($id === null || ! is_string($title) || $priceCents === null) {
            throw LidlException::layoutChanged();
        }

        $keyfacts = self::section($tile['keyfacts'] ?? null);
        $basePrice = self::section($price['basePrice'] ?? null);

        return new self(
            id: $id,
            title: $title,
            url: Text::absoluteUrl($tile['canonicalUrl'] ?? null),
            category: Json::optionalString($tile['category'] ?? null),
            categoryPath: Json::optionalString($keyfacts['wonCategoryPrimary'] ?? null),
            inStoreOnly: ($tile['online'] ?? null) !== true,
            priceCents: $priceCents,
            previousPriceCents: Text::cents($price['oldPrice'] ?? null) ?? Text::cents($discount['deletedPrice'] ?? null),
            discountPercent: Json::optionalInteger($discount['percentageDiscount'] ?? null),
            packaging: LidlPlusPrice::packaging($price),
            unitPriceText: Json::optionalString($basePrice['text'] ?? null),
            priceValidFrom: Json::optionalString($price['startDate'] ?? null),
            priceValidUntil: Json::optionalString($price['endDate'] ?? null),
            lidlPlus: LidlPlusPrice::fromTile($tile),
            imageUrl: self::imageUrl($tile),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'category' => $this->category,
            'categoryPath' => $this->categoryPath,
            'inStoreOnly' => $this->inStoreOnly,
            'priceCents' => $this->priceCents,
            'previousPriceCents' => $this->previousPriceCents,
            'discountPercent' => $this->discountPercent,
            'packaging' => $this->packaging,
            'unitPriceText' => $this->unitPriceText,
            'priceValidFrom' => $this->priceValidFrom,
            'priceValidUntil' => $this->priceValidUntil,
            'lidlPlus' => $this->lidlPlus,
            'imageUrl' => $this->imageUrl,
        ];
    }

    private static function productId(mixed $value): ?int
    {
        $id = Json::optionalInteger($value);

        return $id !== null && $id >= 1 ? $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function section(mixed $value): array
    {
        return $value instanceof stdClass || (is_array($value) && ! array_is_list($value)) ? Json::object($value) : [];
    }

    /**
     * @param  array<string, mixed>  $tile
     */
    private static function imageUrl(array $tile): ?string
    {
        $image = $tile['image'] ?? null;

        if (is_string($image) && str_starts_with($image, 'https://')) {
            return $image;
        }

        $list = $tile['imageList'] ?? null;

        if (is_array($list) && array_is_list($list)) {
            foreach ($list as $candidate) {
                if (is_string($candidate) && str_starts_with($candidate, 'https://')) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
