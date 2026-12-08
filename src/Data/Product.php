<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;
use stdClass;

final readonly class Product implements JsonSerializable
{
    /**
     * @param  list<string>  $imageUrls
     */
    public function __construct(
        public int $id,
        public string $title,
        public ?string $brand,
        public ?string $gtin,
        public ?int $priceCents,
        public string $currency,
        public ?string $availability,
        public bool $inStoreOnly,
        public array $imageUrls,
        public int|float|null $ratingValue,
        public ?int $ratingCount,
        public ?string $description,
        public string $url,
    ) {}

    /**
     * Maps the schema.org Product of a product page.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromJsonLd(array $data, string $requestedUrl): self
    {
        $id = Json::optionalInteger($data['sku'] ?? null);
        $title = $data['name'] ?? null;

        if ($id === null || $id < 1 || ! is_string($title)) {
            throw LidlException::layoutChanged();
        }

        $offer = self::first($data['offers'] ?? null);
        $availability = Json::optionalString($offer['availability'] ?? null);
        $availability = $availability === null ? null : preg_replace('~^https?://schema\.org/~', '', $availability);
        $rating = self::first($data['aggregateRating'] ?? null);
        $brand = self::first($data['brand'] ?? null);

        return new self(
            id: $id,
            title: $title,
            brand: Json::optionalString($brand['name'] ?? null),
            gtin: self::gtin($data),
            priceCents: Text::cents($offer['price'] ?? null),
            currency: Json::optionalString($offer['priceCurrency'] ?? null) ?? 'EUR',
            availability: $availability,
            inStoreOnly: $availability === 'InStoreOnly',
            imageUrls: self::imageUrls($data['image'] ?? null),
            ratingValue: Json::optionalNumber($rating['ratingValue'] ?? null),
            ratingCount: Json::optionalInteger($rating['ratingCount'] ?? null),
            description: Text::clean(Json::optionalString($data['description'] ?? null)),
            url: Text::absoluteUrl($data['url'] ?? null) ?? $requestedUrl,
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
            'brand' => $this->brand,
            'gtin' => $this->gtin,
            'priceCents' => $this->priceCents,
            'currency' => $this->currency,
            'availability' => $this->availability,
            'inStoreOnly' => $this->inStoreOnly,
            'imageUrls' => $this->imageUrls,
            'ratingValue' => $this->ratingValue,
            'ratingCount' => $this->ratingCount,
            'description' => $this->description,
            'url' => $this->url,
        ];
    }

    /**
     * An object, or the first object of a list; an empty array otherwise.
     *
     * @return array<string, mixed>
     */
    private static function first(mixed $value): array
    {
        if (is_array($value) && array_is_list($value)) {
            $value = $value[0] ?? null;
        }

        return $value instanceof stdClass || (is_array($value) && $value !== [] && ! array_is_list($value)) ? Json::object($value) : [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function gtin(array $data): ?string
    {
        $gtin13 = $data['gtin13'] ?? null;

        if (is_array($gtin13) && array_is_list($gtin13) && is_string($gtin13[0] ?? null)) {
            return $gtin13[0];
        }

        if (is_string($gtin13)) {
            return $gtin13;
        }

        return Json::optionalString($data['gtin'] ?? null);
    }

    /**
     * @return list<string>
     */
    private static function imageUrls(mixed $image): array
    {
        $candidates = is_array($image) && array_is_list($image) ? $image : [$image];

        return array_values(array_filter($candidates, static fn (mixed $url): bool => is_string($url) && str_starts_with($url, 'https://')));
    }
}
