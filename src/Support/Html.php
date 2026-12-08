<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Support;

use JsonException;
use stdClass;

/**
 * Small, script-free extraction helpers over server-rendered HTML.
 */
final class Html
{
    /**
     * The decoded objects of every application/ld+json script, in document order. Scripts that do not parse to an
     * object are skipped.
     *
     * @return list<array<string, mixed>>
     */
    public static function jsonLd(string $html): array
    {
        preg_match_all('~<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $matches);

        $objects = [];
        foreach ($matches[1] as $script) {
            try {
                $decoded = Json::decode($script);
            } catch (JsonException) {
                continue;
            }

            if ($decoded instanceof stdClass) {
                $decoded = get_object_vars($decoded);
            }

            if (is_array($decoded) && ! array_is_list($decoded)) {
                /** @var array<string, mixed> $decoded */
                $objects[] = $decoded;
            }
        }

        return $objects;
    }

    /**
     * The first JSON-LD object with the given @type.
     *
     * @return array<string, mixed>|null
     */
    public static function firstJsonLdOfType(string $html, string $type): ?array
    {
        foreach (self::jsonLd($html) as $object) {
            if (($object['@type'] ?? null) === $type) {
                return $object;
            }
        }

        return null;
    }

    /**
     * The entity-decoded values of every data-grid-data attribute, in document order.
     *
     * @return list<string>
     */
    public static function gridData(string $html): array
    {
        preg_match_all('/data-grid-data="([^"]*)"/', $html, $matches);

        return array_map(
            static fn (string $value): string => html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $matches[1],
        );
    }

    /**
     * The cleaned first <h1>, else the cleaned <title>.
     */
    public static function title(string $html): ?string
    {
        foreach (['h1', 'title'] as $tag) {
            if (preg_match('~<'.$tag.'\b[^>]*>(.*?)</'.$tag.'>~is', $html, $match) === 1) {
                $title = Text::clean($match[1]);

                if ($title !== null) {
                    return $title;
                }
            }
        }

        return null;
    }
}
