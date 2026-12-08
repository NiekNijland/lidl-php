<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Resource;

use NiekNijland\Lidl\Data\Offer;
use NiekNijland\Lidl\Support\Input;

/**
 * "Current offers visible in the catalogue", derived from the first batch of tiles of the food category pages. It is
 * not a complete list: the folder's key words and alt text are the complete textual source.
 */
final readonly class Offers
{
    /**
     * Food categories in request order, with the canonical slugs lidl.nl redirects to (checked live on 2026-12-08;
     * ontbijtgranen/h10096153 was dropped because it answers 404).
     */
    public const array DEFAULT_CATEGORIES = [
        '/h/groenten-fruit/h10071012',
        '/h/vlees-gevogelte/h10095752',
        '/h/vis-zeevruchten/h10071050',
        '/h/kaas-zuivel-eieren/h10095761',
        '/h/bakkerij/h10096086',
        '/h/vers-brood/h10096088',
        '/h/voorraadkast/h10096095',
        '/h/sauzen-olie-kruiden/h10096110',
        '/h/kant-en-klaar-maaltijden/h10071020',
        '/h/diepvriesvoeding-diepvriesvoeding/h10071049',
        '/h/snoep-snacks/h10096205',
        '/h/dranken/h10071022',
        '/h/koffie-thee-cacao/h10071683',
        '/h/wijn-bier-sterke-drank/h10096268',
    ];

    public function __construct(private Catalogue $catalogue) {}

    /**
     * Fetches the categories one after another, de-duplicates by product id (the first category wins) and keeps the
     * items that carry a Lidl Plus price or a markdown. A failing category fails the whole call.
     *
     * @param  list<string>  $categories  1 to 20 distinct category paths
     * @return list<Offer>
     */
    public function current(array $categories = self::DEFAULT_CATEGORIES): array
    {
        $offers = [];

        foreach (Input::categoryPaths($categories) as $path) {
            foreach ($this->catalogue->category($path)->items as $item) {
                if (isset($offers[$item->id])) {
                    continue;
                }

                $offer = Offer::fromItem($item, $path);

                if ($offer instanceof Offer) {
                    $offers[$item->id] = $offer;
                }
            }
        }

        return array_values($offers);
    }
}
