<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Resource;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Data\Leaflet;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\HttpClient;
use NiekNijland\Lidl\Support\ClockInterface;
use NiekNijland\Lidl\Support\Input;
use NiekNijland\Lidl\Support\Json;

/**
 * The weekly folder (leaflet), including pages with alt text and key words and the linked non-food products.
 */
final readonly class Leaflets
{
    public function __construct(
        private HttpClient $http,
        private ClockInterface $clock,
        private Config $config,
    ) {}

    /**
     * The main folder of the ISO week of $date (a DateTimeInterface, or a YYYY-MM-DD calendar date; default: today in
     * Europe/Amsterdam). Slug hah-wk<WW>-<YYYY>; for weeks 1 to 9 the padded slug is tried first, then the unpadded
     * one. Reason not_found when no folder is published for that week.
     */
    public function current(DateTimeInterface|string|null $date = null): Leaflet
    {
        $day = $this->day($date);
        $year = $day->format('o');
        $week = $day->format('W');
        $slugs = ['hah-wk'.$week.'-'.$year];

        if ($week[0] === '0') {
            $slugs[] = 'hah-wk'.$week[1].'-'.$year;
        }

        foreach ($slugs as $slug) {
            try {
                return $this->fetch($slug);
            } catch (LidlException $exception) {
                if ($exception->reason !== Reason::NotFound) {
                    throw $exception;
                }
            }
        }

        throw LidlException::notFound('No folder is published for this week.', 404);
    }

    /**
     * A folder by slug (for example hah-wk50-2026 or special-deluxe-kerst-2026).
     */
    public function get(string $slug): Leaflet
    {
        try {
            return $this->fetch(Input::slug($slug));
        } catch (LidlException $exception) {
            throw $exception->reason === Reason::NotFound ? LidlException::notFound('Folder not found.', 404) : $exception;
        }
    }

    private function fetch(string $slug): Leaflet
    {
        $body = $this->http->getJson($this->config->leafletsBaseUrl.'/v4/flyer?'.http_build_query(['flyer_identifier' => $slug], '', '&', PHP_QUERY_RFC3986));

        if (($body['success'] ?? null) !== true || ! isset($body['flyer'])) {
            throw LidlException::malformed();
        }

        return Leaflet::fromArray($slug, Json::object($body['flyer']));
    }

    private function day(DateTimeInterface|string|null $date): DateTimeImmutable
    {
        $amsterdam = new DateTimeZone('Europe/Amsterdam');

        if ($date === null) {
            return (new DateTimeImmutable('@'.$this->clock->now()))->setTimezone($amsterdam);
        }

        if ($date instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($date)->setTimezone($amsterdam);
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $amsterdam);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw LidlException::invalidArgument('The date must be a valid YYYY-MM-DD date.');
        }

        return $parsed;
    }
}
