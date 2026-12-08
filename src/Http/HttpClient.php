<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Support\ClockInterface;
use NiekNijland\Lidl\Support\Json;
use SensitiveParameter;

/**
 * The resilience layer around one TransportInterface. Everything here is a read: GET only, request spacing across all
 * hosts, bounded retries, no redirects for APIs, a validated redirect policy for pages, status mapping and bot
 * challenge detection. It can only request URLs its callers build from the configured base URLs plus fixed paths.
 */
final class HttpClient
{
    private const int MAX_PAGE_REDIRECTS = 2;

    private ?int $lastExchangeEnd = null;

    public function __construct(
        private readonly TransportInterface $transport,
        private readonly ClockInterface $clock,
        private readonly Config $config,
    ) {}

    /**
     * One read with spacing and retries. Returns the final response of any status; only a failure to get a response
     * is an exception.
     *
     * @param  array<string, string>  $headers
     */
    public function exchange(string $url, string $accept, #[SensitiveParameter] array $headers = []): Response
    {
        $request = new Request('GET', $url, ['Accept' => $accept, 'User-Agent' => $this->config->userAgent, ...$headers], $this->config->timeout, $this->config->connectTimeout);
        $attempts = $this->config->readAttempts;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->pace();

            try {
                $response = $this->transport->send($request);
            } catch (ConnectionException) {
                $this->lastExchangeEnd = $this->clock->nowMilliseconds();

                if ($attempt < $attempts) {
                    $this->clock->sleepMilliseconds(250 * $attempt);

                    continue;
                }

                throw new LidlException(Reason::Connection, 'Cannot reach Lidl. Check connectivity before trying again.');
            } catch (ResponseTooLargeException) {
                $this->lastExchangeEnd = $this->clock->nowMilliseconds();

                throw new LidlException(Reason::InvalidResponse, 'The Lidl response is too large.');
            }

            $this->lastExchangeEnd = $this->clock->nowMilliseconds();
            $retryAfter = $this->retryAfter($response);

            if (($response->status >= 500 || $response->status === 429) && $attempt < $attempts && ($retryAfter === null || $retryAfter <= 2)) {
                $this->clock->sleepMilliseconds(($retryAfter ?? 1) * 1000);

                continue;
            }

            return $response;
        }

        throw LidlException::malformed();
    }

    /**
     * GETs a JSON API endpoint (never follows redirects) and returns the decoded top-level object.
     *
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function getJson(string $url, #[SensitiveParameter] array $headers = []): array
    {
        return $this->decodeJson($this->exchange($url, 'application/json', $headers));
    }

    /**
     * @return array<string, mixed>
     */
    public function decodeJson(Response $response): array
    {
        $this->assertSuccessful($response);

        if (! str_contains(strtolower($response->header('content-type')), 'json')) {
            throw LidlException::accessDenied($response->status);
        }

        $this->assertSize($response);
        $data = $response->decoded();

        if ($data === null) {
            throw new LidlException(Reason::InvalidResponse, 'Lidl returned a non-JSON response.', $response->status);
        }

        return Json::object($data);
    }

    /**
     * GETs one page of the Lidl website. Up to two redirects are followed, each only to the same origin and to a path
     * that matches $pattern again (a slug fix is allowed). HTML is checked for bot challenges.
     *
     * @param  non-empty-string  $pattern  Anchored regular expression every followed path must match.
     */
    public function getPage(string $path, string $pattern, string $contentType = 'text/html'): string
    {
        for ($redirects = 0; ; $redirects++) {
            $response = $this->exchange($this->config->websiteBaseUrl.$path, $contentType);

            if ($response->status >= 300 && $response->status < 400) {
                if ($redirects === self::MAX_PAGE_REDIRECTS) {
                    throw new LidlException(Reason::Redirect, 'Lidl returned too many redirects.', $response->status);
                }

                $path = $this->redirectPath($response, $pattern);

                continue;
            }

            return $this->decodePage($response, $contentType);
        }
    }

    public function failure(Response $response): LidlException
    {
        $status = $response->status;
        $retryAfter = $this->retryAfter($response);

        if ($status >= 300 && $status < 400) {
            return new LidlException(Reason::Redirect, 'Lidl redirected an API request. Redirects are not followed.', $status);
        }

        return match ($status) {
            403 => LidlException::accessDenied(403),
            404 => LidlException::notFound('Lidl request failed (HTTP 404).', 404),
            429 => new LidlException(Reason::RateLimited, 'Lidl request failed (HTTP 429).', 429, $retryAfter),
            default => new LidlException(Reason::Upstream, 'Lidl request failed (HTTP '.$status.').', $status, $retryAfter),
        };
    }

    public function assertSuccessful(Response $response): void
    {
        if (! $response->successful()) {
            throw $this->failure($response);
        }
    }

    private function decodePage(Response $response, string $contentType): string
    {
        $this->assertSuccessful($response);

        if (! str_contains(strtolower($response->header('content-type')), substr($contentType, (int) strpos($contentType, '/') + 1))) {
            throw LidlException::accessDenied($response->status);
        }

        $this->assertSize($response);

        if ($contentType === 'text/html' && $this->looksLikeChallenge($response->body)) {
            throw LidlException::accessDenied($response->status);
        }

        return $response->body;
    }

    private function assertSize(Response $response): void
    {
        if (strlen($response->body) > Response::MAX_BODY_BYTES) {
            throw new LidlException(Reason::InvalidResponse, 'The Lidl response is too large.', $response->status);
        }
    }

    /**
     * Case-insensitive "just a moment", "access denied", "captcha" or "are you a robot" in the markup. Script and style
     * blocks are ignored: real pages carry a captcha site key in their inline configuration.
     */
    private function looksLikeChallenge(string $html): bool
    {
        $markup = preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is', ' ', $html) ?? $html;

        return preg_match('/just a moment|access denied|captcha|are you a robot/i', $markup) === 1;
    }

    private function redirectPath(Response $response, string $pattern): string
    {
        $path = $this->localPath($response->header('location'), $pattern);

        if ($path === null) {
            throw new LidlException(Reason::Redirect, 'Lidl redirected to an unexpected location.', $response->status);
        }

        return $path;
    }

    /**
     * The path of a redirect target when it stays on the configured website origin and matches the pattern.
     */
    private function localPath(string $location, string $pattern): ?string
    {
        if (str_starts_with($location, '/') && ! str_starts_with($location, '//')) {
            return preg_match($pattern, $location) === 1 ? $location : null;
        }

        $target = parse_url($location);
        $base = parse_url($this->config->websiteBaseUrl);

        if ($target === false || $base === false
            || ($target['scheme'] ?? '') !== ($base['scheme'] ?? '')
            || strcasecmp($target['host'] ?? '', $base['host'] ?? '') !== 0
            || ($target['port'] ?? null) !== ($base['port'] ?? null)
            || isset($target['user'])
            || isset($target['pass'])
            || isset($target['query'])
            || isset($target['fragment'])
            || preg_match('/[\x00-\x20\x7f\\\\]/', $location) === 1) {
            return null;
        }

        $path = $target['path'] ?? '';

        return preg_match($pattern, $path) === 1 ? $path : null;
    }

    private function retryAfter(Response $response): ?int
    {
        $header = $response->header('retry-after');

        return $header === '' ? null : RetryAfter::parse($header, $this->clock->now());
    }

    private function pace(): void
    {
        $interval = $this->config->requestInterval;

        if ($interval <= 0 || $this->lastExchangeEnd === null) {
            return;
        }

        $wait = $interval - ($this->clock->nowMilliseconds() - $this->lastExchangeEnd);

        if ($wait > 0) {
            $this->clock->sleepMilliseconds($wait);
        }
    }
}
