<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use RuntimeException;

/**
 * A response body exceeded Response::MAX_BODY_BYTES. Transports may raise it to stop a transfer early; the client
 * reports it as invalid_response and never retries.
 */
final class ResponseTooLargeException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The response body is too large.');
    }
}
