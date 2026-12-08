<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Data;

use JsonSerializable;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;
use stdClass;

final readonly class LidlPlusPrice implements JsonSerializable
{
    public function __construct(
        public int $priceCents,
        public ?string $packaging,
        public ?string $label,
        public ?string $highlight,
        public ?string $validFrom,
        public ?string $validUntil,
    ) {}

    /**
     * The Lidl Plus price of a tile, or null unless `lidlPlus` is a non-empty list whose first element has a numeric
     * `price.price`. The validity window comes from the lowest numeric price region.
     *
     * @param  array<string, mixed>  $tile
     */
    public static function fromTile(array $tile): ?self
    {
        $entries = $tile['lidlPlus'] ?? null;

        if (! is_array($entries) || ! array_is_list($entries) || $entries === [] || ! self::isObject($entries[0])) {
            return null;
        }

        $entry = Json::object($entries[0]);
        $price = self::isObject($entry['price'] ?? null) ? Json::object($entry['price']) : [];
        $cents = Text::cents($price['price'] ?? null);

        if ($cents === null) {
            return null;
        }

        $window = self::window($tile['regionsPrices'] ?? null);

        return new self(
            $cents,
            self::packaging($price),
            Json::optionalString($entry['lidlPlusText'] ?? null),
            Json::optionalString($entry['highlightText'] ?? null),
            Json::optionalString($window['startDate'] ?? null),
            Json::optionalString($window['endDate'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'priceCents' => $this->priceCents,
            'packaging' => $this->packaging,
            'label' => $this->label,
            'highlight' => $this->highlight,
            'validFrom' => $this->validFrom,
            'validUntil' => $this->validUntil,
        ];
    }

    /**
     * @param  array<string, mixed>  $price
     */
    public static function packaging(array $price): ?string
    {
        $packaging = $price['packaging'] ?? null;

        return self::isObject($packaging) ? Json::optionalString(Json::object($packaging)['text'] ?? null) : null;
    }

    private static function isObject(mixed $value): bool
    {
        return $value instanceof stdClass || (is_array($value) && ! array_is_list($value));
    }

    /**
     * @return array<string, mixed>
     */
    private static function window(mixed $regions): array
    {
        if (! self::isObject($regions)) {
            return [];
        }

        $numeric = [];
        foreach (Json::members($regions) as $key => $region) {
            if (preg_match('/^[0-9]+$/D', (string) $key) === 1) {
                $numeric[(int) $key] = $region;
            }
        }

        if ($numeric === []) {
            return [];
        }

        ksort($numeric);
        $region = reset($numeric);
        $plus = self::isObject($region) ? (Json::object($region)['currentLidlPlusPrice'] ?? null) : null;
        $price = self::isObject($plus) ? (Json::object($plus)['price'] ?? null) : null;

        return self::isObject($price) ? Json::object($price) : [];
    }
}
