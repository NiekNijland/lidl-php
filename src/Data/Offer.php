<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Text;

final readonly class Offer implements JsonSerializable
{
    public const string KIND_LIDL_PLUS = 'lidl_plus';

    public const string KIND_MARKDOWN = 'markdown';

    public function __construct(
        public int $id,
        public string $title,
        public ?string $url,
        public string $categoryPath,
        public string $kind,
        public int $priceCents,
        public ?int $previousPriceCents,
        public ?int $discountPercent,
        public ?string $packaging,
        public ?string $unitPriceText,
        public ?string $validFrom,
        public ?string $validUntil,
        public ?string $imageUrl,
    ) {}

    /**
     * Derives an offer from a catalogue item: a Lidl Plus price wins over a markdown; an item without either is not
     * an offer (null).
     */
    public static function fromItem(CatalogueItem $item, string $categoryPath): ?self
    {
        $plus = $item->lidlPlus;

        if ($plus instanceof LidlPlusPrice) {
            return new self(
                $item->id,
                $item->title,
                $item->url,
                $categoryPath,
                self::KIND_LIDL_PLUS,
                $plus->priceCents,
                $item->priceCents,
                Text::percent($plus->highlight) ?? self::computedPercent($plus->priceCents, $item->priceCents),
                $plus->packaging ?? $item->packaging,
                $item->unitPriceText,
                $plus->validFrom,
                $plus->validUntil,
                $item->imageUrl,
            );
        }

        if ($item->previousPriceCents !== null && $item->previousPriceCents > $item->priceCents) {
            return new self(
                $item->id,
                $item->title,
                $item->url,
                $categoryPath,
                self::KIND_MARKDOWN,
                $item->priceCents,
                $item->previousPriceCents,
                $item->discountPercent,
                $item->packaging,
                $item->unitPriceText,
                $item->priceValidFrom,
                $item->priceValidUntil,
                $item->imageUrl,
            );
        }

        return null;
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
            'categoryPath' => $this->categoryPath,
            'kind' => $this->kind,
            'priceCents' => $this->priceCents,
            'previousPriceCents' => $this->previousPriceCents,
            'discountPercent' => $this->discountPercent,
            'packaging' => $this->packaging,
            'unitPriceText' => $this->unitPriceText,
            'validFrom' => $this->validFrom,
            'validUntil' => $this->validUntil,
            'imageUrl' => $this->imageUrl,
        ];
    }

    private static function computedPercent(int $plusCents, int $regularCents): ?int
    {
        return $regularCents > 0 ? (int) round((1 - $plusCents / $regularCents) * 100) : null;
    }
}
