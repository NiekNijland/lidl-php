<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use JsonException;
use NiekNijland\Lidl\Support\Json;

final readonly class Response
{
    /** Bodies larger than this are rejected as invalid_response. */
    public const int MAX_BODY_BYTES = 8_000_000;

    /** @var array<string, string> */
    public array $headers;

    /**
     * @param  array<string, string>  $headers  Header names are lower-cased on construction.
     */
    public function __construct(
        public int $status,
        public string $body = '',
        array $headers = [],
    ) {
        $normalised = [];
        foreach ($headers as $name => $value) {
            $normalised[strtolower($name)] = $value;
        }

        $this->headers = $normalised;
    }

    /**
     * A JSON response. The content type defaults to application/json.
     *
     * @param  array<array-key, mixed>|object  $payload
     * @param  array<string, string>  $headers
     */
    public static function json(array|object $payload, int $status = 200, array $headers = []): self
    {
        return new self(
            $status,
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ['content-type' => 'application/json', ...$headers],
        );
    }

    /**
     * An HTML response. The content type defaults to text/html.
     *
     * @param  array<string, string>  $headers
     */
    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self($status, $html, ['content-type' => 'text/html; charset=utf-8', ...$headers]);
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Decodes the body; null when it is not valid JSON.
     */
    public function decoded(): mixed
    {
        try {
            return Json::decode($this->body);
        } catch (JsonException) {
            return null;
        }
    }
}
