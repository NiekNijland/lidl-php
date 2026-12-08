<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Support;

interface ClockInterface
{
    /**
     * Current unix time in whole seconds.
     */
    public function now(): int;

    /**
     * Current time in milliseconds on a monotonic scale. Only differences are meaningful.
     */
    public function nowMilliseconds(): int;

    public function sleepMilliseconds(int $milliseconds): void;
}
