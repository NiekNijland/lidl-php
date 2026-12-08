<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

interface TransportInterface
{
    /**
     * Performs exactly one HTTP exchange. Must not follow redirects, retry or throw on HTTP error statuses, and must
     * stop reading after Response::MAX_BODY_BYTES + 1 bytes of body.
     *
     * @throws ConnectionException when no response could be obtained
     * @throws ResponseTooLargeException when the body exceeds the limit and the transfer was stopped
     */
    public function send(Request $request): Response;
}
