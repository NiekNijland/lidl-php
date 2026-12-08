<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Http;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Throwable;

final readonly class GuzzleTransport implements TransportInterface
{
    private ClientInterface $client;

    public function __construct(?ClientInterface $client = null)
    {
        $this->client = $client ?? new Client;
    }

    public function send(Request $request): Response
    {
        $options = [
            'headers' => $request->headers,
            'timeout' => $request->timeout,
            'connect_timeout' => $request->connectTimeout,
            'http_errors' => false,
            'allow_redirects' => false,
            'decode_content' => 'gzip',
            'cookies' => false,
            'progress' => static function (int $downloadTotal, int $downloaded): void {
                if ($downloaded > Response::MAX_BODY_BYTES) {
                    throw new ResponseTooLargeException;
                }
            },
        ];

        try {
            $response = $this->client->request($request->method, $request->url, $options);
        } catch (GuzzleException $exception) {
            // Guzzle exceptions embed the request (URL, headers), so nothing of them is carried over.
            throw $this->isTooLarge($exception) ? new ResponseTooLargeException : new ConnectionException('The HTTP exchange could not be completed.');
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            $headers[(string) $name] = implode(', ', $values);
        }

        return new Response($response->getStatusCode(), (string) $response->getBody(), $headers);
    }

    private function isTooLarge(Throwable $exception): bool
    {
        for ($current = $exception; $current instanceof Throwable; $current = $current->getPrevious()) {
            if ($current instanceof ResponseTooLargeException) {
                return true;
            }
        }

        return false;
    }
}
