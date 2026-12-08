<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Support;

use JsonException;
use NiekNijland\Lidl\Exception\LidlException;
use stdClass;

/**
 * Generic JSON values are PHP arrays in upstream key order. A JSON object without members is kept as an empty
 * stdClass by decode(), so that it is not confused with an empty list and survives re-encoding as {}.
 */
final class Json
{
    /**
     * @param  int<1, max>  $depth
     *
     * @throws JsonException
     */
    public static function decode(string $json, int $depth = 512): mixed
    {
        return self::normalise(json_decode($json, false, $depth, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public static function object(mixed $value): array
    {
        if ($value instanceof stdClass) {
            return get_object_vars($value);
        }

        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw LidlException::malformed();
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * The members of a JSON object whose keys are data (they may look numeric, so they are array keys, not names).
     *
     * @return array<array-key, mixed>
     */
    public static function members(mixed $value): array
    {
        return self::object($value);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function objects(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw LidlException::malformed();
        }

        return array_map(static fn (mixed $item): array => self::object($item), $value);
    }

    public static function string(mixed $value): string
    {
        if (! is_string($value)) {
            throw LidlException::malformed();
        }

        return $value;
    }

    public static function integer(mixed $value, int $minimum = 0): int
    {
        if (! is_int($value) || $value < $minimum) {
            throw LidlException::malformed();
        }

        return $value;
    }

    public static function boolean(mixed $value): bool
    {
        if (! is_bool($value)) {
            throw LidlException::malformed();
        }

        return $value;
    }

    /**
     * A string, or null when the value is absent or not a string.
     */
    public static function optionalString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * An integer (also a digit-only string or an integral float), or null.
     */
    public static function optionalInteger(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?[0-9]{1,15}$/D', $value) === 1) {
            return (int) $value;
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e15) {
            return (int) $value;
        }

        return null;
    }

    /**
     * A finite number as the upstream wrote it (int stays int, float stays float), or null.
     */
    public static function optionalNumber(mixed $value): int|float|null
    {
        if (is_int($value) || (is_float($value) && is_finite($value))) {
            return $value;
        }

        return null;
    }

    public static function optionalBoolean(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    /**
     * A list of arrays or an absent value (null), which is an empty list. Anything else is malformed.
     *
     * @return list<array<string, mixed>>
     */
    public static function optionalObjects(mixed $value): array
    {
        return $value === null ? [] : self::objects($value);
    }

    private static function normalise(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(self::normalise(...), $value);
        }

        if (! $value instanceof stdClass) {
            return $value;
        }

        $members = get_object_vars($value);

        if ($members === []) {
            return $value;
        }

        $normalised = [];
        foreach ($members as $key => $member) {
            $normalised[$key] = self::normalise($member);
        }

        if (! array_is_list($normalised)) {
            return $normalised;
        }

        // An object with keys "0", "1", ... would turn into a list; keep it an object.
        $object = new stdClass;
        foreach ($normalised as $key => $member) {
            $object->{(string) $key} = $member;
        }

        return $object;
    }
}
