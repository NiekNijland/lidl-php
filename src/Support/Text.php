<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Support;

/**
 * Text and number helpers shared by every mapper.
 */
final class Text
{
    public const string CANONICAL_ORIGIN = 'https://www.lidl.nl';

    /** Whitespace as defined for clean(): the same set in every port. */
    private const string WHITESPACE = '[\x{0009}-\x{000D}\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]+';

    /**
     * Euros (a JSON number or a numeric string) to whole cents, rounded half away from zero. Null when the value is
     * absent, negative, not finite or not numeric.
     */
    public static function cents(mixed $value): ?int
    {
        if (is_string($value) && preg_match('/^[0-9]+(?:\.[0-9]+)?$/D', $value) === 1) {
            $value = (float) $value;
        }

        if ((! is_int($value) && ! is_float($value)) || ! is_finite((float) $value) || $value < 0 || $value > 1e12) {
            return null;
        }

        return (int) round($value * 100);
    }

    /**
     * https://www.lidl.nl plus a path starting with "/"; https:// URLs are kept; anything else is null.
     */
    public static function absoluteUrl(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        if (str_starts_with($value, '/')) {
            return self::CANONICAL_ORIGIN.$value;
        }

        return str_starts_with($value, 'https://') ? $value : null;
    }

    /**
     * Strips tags (each becomes one space), decodes HTML entities, collapses whitespace and trims. Null when nothing
     * is left.
     */
    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $text = preg_replace('/<[^>]*>/', ' ', mb_scrub($html, 'UTF-8')) ?? '';
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/'.self::WHITESPACE.'/u', ' ', $text) ?? '');

        return $text === '' ? null : $text;
    }

    /**
     * The first "NN%" (one to three digits, an optional space before the sign) as an integer.
     */
    public static function percent(?string $text): ?int
    {
        if ($text !== null && preg_match('/([0-9]{1,3}) ?%/', $text, $match) === 1) {
            return (int) $match[1];
        }

        return null;
    }

    /**
     * Formats a coordinate for a query string: "." separator, at most six decimals, no trailing zeros.
     */
    public static function coordinate(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }
}
