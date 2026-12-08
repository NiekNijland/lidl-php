<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Resource;

use JsonException;
use NiekNijland\Lidl\Data\CatalogueItem;
use NiekNijland\Lidl\Data\CategoryPage;
use NiekNijland\Lidl\Data\Product;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Support\Html;
use NiekNijland\Lidl\Support\Input;
use NiekNijland\Lidl\Support\Json;
use NiekNijland\Lidl\Support\Text;

/**
 * The in-store catalogue pages of lidl.nl. Only the first batch of tiles of a category is available (4 to 75 items):
 * paging, search and sorting are disallowed by robots.txt and cannot be requested.
 */
final readonly class Catalogue
{
    public function __construct(private HttpClient $http) {}

    /**
     * @param  string  $path  /h/<slug>/h<id>, or the full https://www.lidl.nl URL of such a page
     */
    public function category(string $path): CategoryPage
    {
        $path = Input::categoryPath($path);
        $html = $this->page($path, Input::CATEGORY_PATTERN);

        $items = [];
        foreach (Html::gridData($html) as $data) {
            $item = CatalogueItem::fromTile($this->tile($data));
            $items[$item->id] ??= $item;
        }

        return new CategoryPage(Text::CANONICAL_ORIGIN.$path, Html::title($html), array_values($items));
    }

    /**
     * @param  string  $path  /p/<slug>/p<id>, or the full https://www.lidl.nl URL of such a page
     */
    public function product(string $path): Product
    {
        $path = Input::productPath($path);
        $html = $this->page($path, Input::PRODUCT_PATTERN);
        $product = Html::firstJsonLdOfType($html, 'Product');

        if ($product === null) {
            throw LidlException::layoutChanged();
        }

        return Product::fromJsonLd($product, Text::CANONICAL_ORIGIN.$path);
    }

    /**
     * @param  non-empty-string  $pattern
     */
    private function page(string $path, string $pattern): string
    {
        try {
            return $this->http->getPage($path, $pattern);
        } catch (LidlException $exception) {
            throw $exception->reason === Reason::NotFound ? LidlException::notFound('Page not found.', 404) : $exception;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function tile(string $data): array
    {
        try {
            $tile = Json::decode($data);
        } catch (JsonException) {
            throw LidlException::layoutChanged();
        }

        if ($tile === null || is_scalar($tile) || (is_array($tile) && $tile !== [] && array_is_list($tile))) {
            throw LidlException::layoutChanged();
        }

        return Json::object($tile);
    }
}
