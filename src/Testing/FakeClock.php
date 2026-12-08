<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

use NiekNijland\Lidl\Support\ClockInterface;

/**
 * Clock that never sleeps: it records every sleep and advances its own time instead.
 */
final class FakeClock implements ClockInterface
{
    /** @var list<int> */
    private array $sleeps = [];

    private int $milliseconds;

    public function __construct(int $now = 1_800_000_000)
    {
        $this->milliseconds = $now * 1000;
    }

    public function now(): int
    {
        return intdiv($this->milliseconds, 1000);
    }

    public function nowMilliseconds(): int
    {
        return $this->milliseconds;
    }

    public function sleepMilliseconds(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
        $this->milliseconds += $milliseconds;
    }

    public function setNow(int $now): void
    {
        $this->milliseconds = $now * 1000;
    }

    /**
     * Advances time without recording a sleep (for example the duration of a slow request).
     */
    public function advanceMilliseconds(int $milliseconds): void
    {
        $this->milliseconds += $milliseconds;
    }

    /**
     * Sleep durations in milliseconds, in call order.
     *
     * @return list<int>
     */
    public function sleeps(): array
    {
        return $this->sleeps;
    }
}
