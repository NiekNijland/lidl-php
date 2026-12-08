<?php

declare(strict_types=1);

namespace NiekNijland\Lidl;

use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Geocoding\GeocoderInterface;
use NiekNijland\Lidl\Http\TransportInterface;
use NiekNijland\Lidl\Support\ClockInterface;
use SensitiveParameter;

/**
 * Client configuration. Invalid values fail at construction with reason `configuration`.
 */
final readonly class Config
{
    public const string VERSION = '0.1.0';

    public const string DEFAULT_USER_AGENT = 'lidl-php/'.self::VERSION.' (+https://github.com/NiekNijland/lidl-php)';

    public const string DEFAULT_LEAFLETS_BASE_URL = 'https://endpoints.leaflets.schwarz';

    public const string DEFAULT_STORES_BASE_URL = 'https://live.api.schwarz';

    public const string DEFAULT_WEBSITE_BASE_URL = 'https://www.lidl.nl';

    public const string DEFAULT_GEOCODER_BASE_URL = 'https://api.pdok.nl';

    /** Read attempts, clamped to 1-3. */
    public int $readAttempts;

    public string $leafletsBaseUrl;

    public string $storesBaseUrl;

    public string $websiteBaseUrl;

    public string $geocoderBaseUrl;

    /**
     * @param  int  $timeout  Seconds for a whole request.
     * @param  int  $connectTimeout  Seconds to connect.
     * @param  int  $requestInterval  Minimum spacing between two requests of one client in milliseconds (all hosts), 0 disables it.
     * @param  string|null  $storesApiKey  The store API key. When null it is discovered from the public site once per client.
     */
    public function __construct(
        public string $userAgent = self::DEFAULT_USER_AGENT,
        public int $timeout = 20,
        public int $connectTimeout = 5,
        int $readAttempts = 2,
        public int $requestInterval = 500,
        #[SensitiveParameter] public ?string $storesApiKey = null,
        string $leafletsBaseUrl = self::DEFAULT_LEAFLETS_BASE_URL,
        string $storesBaseUrl = self::DEFAULT_STORES_BASE_URL,
        string $websiteBaseUrl = self::DEFAULT_WEBSITE_BASE_URL,
        string $geocoderBaseUrl = self::DEFAULT_GEOCODER_BASE_URL,
        public ?TransportInterface $transport = null,
        public ?ClockInterface $clock = null,
        public ?GeocoderInterface $geocoder = null,
    ) {
        if ($userAgent === '' || $this->hasControlCharacters($userAgent)) {
            throw LidlException::configuration('The user agent must be a non-empty single line.');
        }

        if ($timeout < 1 || $connectTimeout < 1) {
            throw LidlException::configuration('Timeouts must be at least one second.');
        }

        if ($requestInterval < 0 || $requestInterval > 60_000) {
            throw LidlException::configuration('The request interval must be between 0 and 60000 milliseconds.');
        }

        if ($storesApiKey !== null && preg_match('/^[\x21-\x7e]{8,200}$/D', $storesApiKey) !== 1) {
            throw LidlException::configuration('The stores API key must be 8 to 200 printable characters without spaces.');
        }

        $this->readAttempts = max(1, min(3, $readAttempts));
        $this->leafletsBaseUrl = $this->normaliseBaseUrl($leafletsBaseUrl, 'leaflets');
        $this->storesBaseUrl = $this->normaliseBaseUrl($storesBaseUrl, 'stores');
        $this->websiteBaseUrl = $this->normaliseBaseUrl($websiteBaseUrl, 'website');
        $this->geocoderBaseUrl = $this->normaliseBaseUrl($geocoderBaseUrl, 'geocoder');
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'userAgent' => $this->userAgent,
            'timeout' => $this->timeout,
            'connectTimeout' => $this->connectTimeout,
            'readAttempts' => $this->readAttempts,
            'requestInterval' => $this->requestInterval,
            'storesApiKey' => $this->storesApiKey === null ? null : '[redacted]',
            'leafletsBaseUrl' => $this->leafletsBaseUrl,
            'storesBaseUrl' => $this->storesBaseUrl,
            'websiteBaseUrl' => $this->websiteBaseUrl,
            'geocoderBaseUrl' => $this->geocoderBaseUrl,
        ];
    }

    private function normaliseBaseUrl(string $baseUrl, string $name): string
    {
        $parts = parse_url($baseUrl);

        if ($parts === false
            || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true)
            || ($parts['host'] ?? '') === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || $this->hasControlCharacters($baseUrl)
            || str_contains($baseUrl, ' ')) {
            throw LidlException::configuration('The '.$name.' base URL must be an http(s) URL without credentials, query or fragment.');
        }

        return rtrim($baseUrl, '/');
    }

    private function hasControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x1f\x7f]/', $value) === 1;
    }
}
