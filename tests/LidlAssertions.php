<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests;

use Closure;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;

trait LidlAssertions
{
    /**
     * Runs the callback, expects a LidlException with the given reason and returns it for further assertions.
     */
    private function assertLidlError(Reason $reason, Closure $callback): LidlException
    {
        try {
            $callback();
        } catch (LidlException $exception) {
            $this->assertSame($reason, $exception->reason, $exception->getMessage());

            return $exception;
        }

        $this->fail('Expected LidlException with reason '.$reason->value.'.');
    }
}
