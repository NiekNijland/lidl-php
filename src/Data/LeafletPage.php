<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class LeafletPage implements JsonSerializable
{
    /**
     * @param  list<LeafletLink>  $links
     */
    public function __construct(
        public int $number,
        public ?int $width,
        public ?int $height,
        public ?string $type,
        public ?string $altText,
        public ?string $keyWords,
        public ?string $imageUrl,
        public ?string $zoomUrl,
        public ?string $thumbnailUrl,
        public array $links,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Json::integer($data['number'] ?? null),
            Json::optionalInteger($data['width'] ?? null),
            Json::optionalInteger($data['height'] ?? null),
            Json::optionalString($data['type'] ?? null),
            Json::optionalString($data['altText'] ?? null),
            Json::optionalString($data['keyWords'] ?? null),
            Json::optionalString($data['image'] ?? null),
            Json::optionalString($data['zoom'] ?? null),
            Json::optionalString($data['thumbnail'] ?? null),
            array_map(LeafletLink::fromArray(...), Json::optionalObjects($data['links'] ?? null)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'number' => $this->number,
            'width' => $this->width,
            'height' => $this->height,
            'type' => $this->type,
            'altText' => $this->altText,
            'keyWords' => $this->keyWords,
            'imageUrl' => $this->imageUrl,
            'zoomUrl' => $this->zoomUrl,
            'thumbnailUrl' => $this->thumbnailUrl,
            'links' => $this->links,
        ];
    }
}
