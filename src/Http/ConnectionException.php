<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use RuntimeException;

/**
 * The exchange could not be completed (DNS, connect, TLS, timeout, aborted). Raised by transports; the client retries
 * reads and converts it to a LidlException. The message must not contain URLs or secrets.
 */
final class ConnectionException extends RuntimeException
{
    public function __construct(string $message = 'Connection failed.')
    {
        parent::__construct($message);
    }
}
