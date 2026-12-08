<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;

final readonly class RelatedLeaflet implements JsonSerializable
{
    public function __construct(
        public ?string $id,
        public string $slug,
        public ?string $name,
        public ?string $title,
        public ?string $url,
        public ?string $pdfUrl,
        public ?string $startDate,
        public ?string $endDate,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            Json::optionalString($data['id'] ?? null),
            Json::string($data['slug'] ?? null),
            Json::optionalString($data['name'] ?? null),
            Json::optionalString($data['title'] ?? null),
            Json::optionalString($data['url'] ?? null),
            Json::optionalString($data['pdfUrl'] ?? null),
            Json::optionalString($data['startDate'] ?? null),
            Json::optionalString($data['endDate'] ?? null),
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
            'url' => $this->url,
            'pdfUrl' => $this->pdfUrl,
            'startDate' => $this->startDate,
            'endDate' => $this->endDate,
        ];
    }
}
