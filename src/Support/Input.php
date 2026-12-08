<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Support;

use NiekNijland\Lidl\Exception\LidlException;

/**
 * Validation of caller input. Every failure is a LidlException with reason invalid_argument, raised before any I/O.
 * The path patterns are the URL guard: only these shapes can ever be requested from www.lidl.nl, which keeps search,
 * paging, sorting and id= style URLs (disallowed by robots.txt) out of reach.
 */
final class Input
{
    public const string CATEGORY_PATTERN = '~^/h/[a-z0-9-]{1,100}/h[0-9]{5,10}$~D';

    public const string PRODUCT_PATTERN = '~^/p/[a-z0-9-]{1,150}/p[0-9]{6,12}$~D';

    public const string STORE_PAGE_PATTERN = '~^/s/nl-NL/winkel/[a-z0-9-]{1,80}/[a-z0-9-]{1,80}/?$~D';

    public const string STORE_INDEX_PATH = '/s/nl-NL/winkel/';

    public const string STORE_SCRIPT_PATTERN = '~^/s/storesearch-frontend/[0-9]+_[0-9]+_[0-9]+/entry/index\.js$~D';

    public static function latitude(float $value): float
    {
        if (! is_finite($value) || $value < -90.0 || $value > 90.0) {
            throw LidlException::invalidArgument('The latitude must be between -90 and 90.');
        }

        return $value;
    }

    public static function longitude(float $value): float
    {
        if (! is_finite($value) || $value < -180.0 || $value > 180.0) {
            throw LidlException::invalidArgument('The longitude must be between -180 and 180.');
        }

        return $value;
    }

    public static function radiusKm(int $value): int
    {
        return self::range($value, 1, 50, 'The radius');
    }

    public static function limit(int $value): int
    {
        return self::range($value, 1, 250, 'The limit');
    }

    public static function objectNumber(string $value): string
    {
        if (preg_match('/^NL[0-9]{5}$/D', $value) !== 1) {
            throw LidlException::invalidArgument('The store object number must look like NL00135.');
        }

        return $value;
    }

    public static function slug(string $value): string
    {
        if (preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D', $value) !== 1) {
            throw LidlException::invalidArgument('The folder slug must be 3 to 80 lower-case letters, digits or hyphens.');
        }

        return $value;
    }

    /**
     * Normalises a Dutch postal code to "1012JS" (no space, upper case).
     */
    public static function postalCode(string $value): string
    {
        if (preg_match('/^[1-9][0-9]{3} ?[A-Za-z]{2}$/D', $value) !== 1) {
            throw LidlException::invalidArgument('Supply a Dutch postal code such as 1012 JS.');
        }

        return strtoupper(str_replace(' ', '', $value));
    }

    public static function categoryPath(string $value): string
    {
        return self::path($value, self::CATEGORY_PATTERN, 'Supply a category path such as /h/groenten-fruit/h10071012.');
    }

    public static function productPath(string $value): string
    {
        return self::path($value, self::PRODUCT_PATTERN, 'Supply a product path such as /p/avocado-ready-to-eat/p11150915.');
    }

    public static function storePagePath(string $value): string
    {
        return self::path($value, self::STORE_PAGE_PATTERN, 'Supply a store page path such as /s/nl-NL/winkel/amsterdam/hemonylaan-25a/.');
    }

    /**
     * A distinct list of 1 to 20 valid category paths (full lidl.nl URLs are normalised to their path).
     *
     * @param  array<array-key, mixed>  $categories
     * @return list<string>
     */
    public static function categoryPaths(array $categories): array
    {
        if ($categories === [] || count($categories) > 20 || ! array_is_list($categories)) {
            throw LidlException::invalidArgument('Supply 1 to 20 category paths.');
        }

        $paths = [];
        foreach ($categories as $category) {
            if (! is_string($category)) {
                throw LidlException::invalidArgument('Category paths must be strings.');
            }

            $paths[] = self::categoryPath($category);
        }

        if (count(array_unique($paths)) !== count($paths)) {
            throw LidlException::invalidArgument('Category paths must be distinct.');
        }

        return $paths;
    }

    public static function range(int $value, int $min, int $max, string $what): int
    {
        if ($value < $min || $value > $max) {
            throw LidlException::invalidArgument($what.' must be between '.$min.' and '.$max.'.');
        }

        return $value;
    }

    private static function path(string $value, string $pattern, string $message): string
    {
        if (str_starts_with($value, Text::CANONICAL_ORIGIN.'/')) {
            $value = substr($value, strlen(Text::CANONICAL_ORIGIN));
        }

        if (preg_match($pattern, $value) !== 1) {
            throw LidlException::invalidArgument($message);
        }

        return $value;
    }
}
