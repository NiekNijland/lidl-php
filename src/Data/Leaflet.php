<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class Leaflet implements JsonSerializable
{
    /**
     * @param  list<LeafletPage>  $pages
     * @param  list<LeafletProduct>  $products  Linked non-food products in upstream order.
     * @param  list<RelatedLeaflet>  $related
     */
    public function __construct(
        public string $id,
        public string $slug,
        public ?string $name,
        public ?string $title,
        public ?string $locale,
        public ?string $category,
        public ?string $subcategory,
        public ?bool $isActive,
        public ?string $status,
        public ?string $startDate,
        public ?string $endDate,
        public ?string $offerStartDate,
        public ?string $offerEndDate,
        public ?string $url,
        public ?string $pdfUrl,
        public ?string $thumbnailUrl,
        public array $pages,
        public array $products,
        public array $related,
    ) {}

    /**
     * @param  array<string, mixed>  $flyer
     */
    public static function fromArray(string $slug, array $flyer): self
    {
        $products = [];
        $map = $flyer['products'] ?? null;

        foreach ($map === null ? [] : Json::members($map) as $id => $product) {
            $products[] = LeafletProduct::fromArray((string) $id, Json::object($product));
        }

        return new self(
            id: Json::string($flyer['id'] ?? null),
            slug: $slug,
            name: Json::optionalString($flyer['name'] ?? null),
            title: Json::optionalString($flyer['title'] ?? null),
            locale: Json::optionalString($flyer['locale'] ?? null),
            category: Json::optionalString($flyer['category'] ?? null),
            subcategory: Json::optionalString($flyer['subcategory'] ?? null),
            isActive: Json::optionalBoolean($flyer['isActive'] ?? null),
            status: Json::optionalString($flyer['status'] ?? null),
            startDate: Json::optionalString($flyer['startDate'] ?? null),
            endDate: Json::optionalString($flyer['endDate'] ?? null),
            offerStartDate: Json::optionalString($flyer['offerStartDate'] ?? null),
            offerEndDate: Json::optionalString($flyer['offerEndDate'] ?? null),
            url: Json::optionalString($flyer['flyerUrlAbsolute'] ?? null),
            pdfUrl: Json::optionalString($flyer['pdfUrl'] ?? null),
            thumbnailUrl: Json::optionalString($flyer['thumbnailUrl'] ?? null),
            pages: array_map(LeafletPage::fromArray(...), Json::optionalObjects($flyer['pages'] ?? null)),
            products: $products,
            related: array_map(RelatedLeaflet::fromArray(...), Json::optionalObjects($flyer['relatedFlyers'] ?? null)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'title' => $this->title,
            'locale' => $this->locale,
            'category' => $this->category,
            'subcategory' => $this->subcategory,
            'isActive' => $this->isActive,
            'status' => $this->status,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
            'offerStartDate' => $this->offerStartDate,
            'offerEndDate' => $this->offerEndDate,
            'url' => $this->url,
            'pdfUrl' => $this->pdfUrl,
            'thumbnailUrl' => $this->thumbnailUrl,
            'pages' => $this->pages,
            'products' => $this->products,
            'related' => $this->related,
        ];
    }
}
