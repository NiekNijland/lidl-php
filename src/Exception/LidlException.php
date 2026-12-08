<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Exception;

use RuntimeException;

/**
 * The single error type of the package. Messages never contain response bodies, headers, the store API key or URLs
 * with secrets, and no previous exception is chained (HTTP client exceptions hold the request).
 */
final class LidlException extends RuntimeException
{
    public const string ACCESS_DENIED_HINT = 'Bypassing bot protection is not supported.';

    public function __construct(
        public readonly Reason $reason,
        string $message,
        public readonly ?int $status = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message);
    }

    public static function malformed(): self
    {
        return new self(Reason::InvalidResponse, 'Lidl returned an unexpected response shape. The upstream contract may have changed.');
    }

    public static function layoutChanged(): self
    {
        return new self(Reason::InvalidResponse, 'The Lidl page layout changed.');
    }

    public static function invalidArgument(string $message): self
    {
        return new self(Reason::InvalidArgument, $message);
    }

    public static function configuration(string $message): self
    {
        return new self(Reason::Configuration, $message);
    }

    public static function notFound(string $message, ?int $status = null): self
    {
        return new self(Reason::NotFound, $message, $status);
    }

    public static function accessDenied(int $status): self
    {
        return new self(
            Reason::AccessDenied,
            $status === 403
                ? 'Lidl denied the request (HTTP 403). '.self::ACCESS_DENIED_HINT
                : 'Lidl returned a challenge or unexpected content (HTTP '.$status.'). '.self::ACCESS_DENIED_HINT,
            $status,
        );
    }
}
