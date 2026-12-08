<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Geocoding;

use NiekNijland\Lidl\Data\Coordinates;
use NiekNijland\Lidl\Exception\LidlException;

interface GeocoderInterface
{
    /**
     * Resolves a normalised Dutch postal code (for example "1012JS") to coordinates.
     *
     * @throws LidlException reason not_found when the postal code is unknown
     */
    public function locate(string $postalCode): Coordinates;
}
