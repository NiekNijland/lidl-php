<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Support\Input;

/**
 * The static `x-apikey` of the stores API. A configured key is used as is. Otherwise it is read once per client from
 * the public JavaScript of the site's own store finder and kept in memory only: never written to disk, logged, put
 * in an error or printed.
 */
final class StoreKey
{
    private ?string $discovered = null;

    public function __construct(
        private readonly HttpClient $http,
        private readonly Config $config,
    ) {}

    public function isUserSupplied(): bool
    {
        return $this->config->storesApiKey !== null;
    }

    public function current(): string
    {
        return $this->config->storesApiKey ?? $this->discovered ??= $this->discover();
    }

    /**
     * Forgets a discovered key so the next current() call reads it again.
     */
    public function forget(): void
    {
        $this->discovered = null;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['userSupplied' => $this->isUserSupplied(), 'discovered' => $this->discovered === null ? null : '[redacted]'];
    }

    private function discover(): string
    {
        $index = $this->fetch(Input::STORE_INDEX_PATH, '~^/s/nl-NL/winkel/$~D', 'text/html');

        if (preg_match('~storesearch-frontend/([0-9]+_[0-9]+_[0-9]+)/~', $index, $version) !== 1) {
            throw $this->unavailable();
        }

        $script = $this->fetch('/s/storesearch-frontend/'.$version[1].'/entry/index.js', Input::STORE_SCRIPT_PATTERN, 'text/javascript');

        if (preg_match('/x-apikey`,`([A-Za-z0-9]{32})/', $script, $key) !== 1) {
            throw $this->unavailable();
        }

        return $key[1];
    }

    /**
     * @param  non-empty-string  $pattern
     */
    private function fetch(string $path, string $pattern, string $contentType): string
    {
        try {
            return $this->http->getPage($path, $pattern, $contentType);
        } catch (LidlException $exception) {
            throw $exception->reason === Reason::NotFound ? $this->unavailable() : $exception;
        }
    }

    private function unavailable(): LidlException
    {
        return new LidlException(Reason::KeyUnavailable, 'The Lidl store API key could not be found. Supply stores_api_key.');
    }
}
