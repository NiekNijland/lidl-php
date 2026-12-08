<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\GuzzleTransport;
use NiekNijland\Lidl\Http\Request;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Http\ResponseTooLargeException;
use PHPUnit\Framework\TestCase;
use Throwable;

final class GuzzleTransportTest extends TestCase
{
    /** @var list<array<string, mixed>> */
    private array $history = [];

    private function transport(MockHandler $mock): GuzzleTransport
    {
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        return new GuzzleTransport(new Client(['handler' => $stack]));
    }

    public function test_sends_method_url_headers_and_maps_the_response(): void
    {
        $transport = $this->transport(new MockHandler([new PsrResponse(200, ['Retry-After' => '5', 'X-Multi' => ['a', 'b']], '{"ok":true}')]));

        $response = $transport->send(new Request('GET', 'https://endpoints.leaflets.schwarz/v4/flyer', ['x-apikey' => 'k', 'Accept' => 'application/json'], 7, 3));

        $this->assertSame(200, $response->status);
        $this->assertSame('{"ok":true}', $response->body);
        $this->assertSame('5', $response->header('retry-after'));
        $this->assertSame('a, b', $response->header('X-Multi'));
        $sent = $this->history[0]['request'];
        $this->assertInstanceOf(PsrRequest::class, $sent);
        $this->assertSame('GET', $sent->getMethod());
        $this->assertSame('k', $sent->getHeaderLine('x-apikey'));
        $this->assertSame(7, $this->history[0]['options']['timeout']);
        $this->assertSame(3, $this->history[0]['options']['connect_timeout']);
        $this->assertSame('gzip', $this->history[0]['options']['decode_content']);
        $this->assertFalse($this->history[0]['options']['cookies']);
    }

    public function test_error_statuses_and_redirects_are_returned_not_thrown_or_followed(): void
    {
        $transport = $this->transport(new MockHandler([
            new PsrResponse(500, [], 'down'),
            new PsrResponse(302, ['Location' => 'https://evil.example/']),
        ]));

        $this->assertSame(500, $transport->send(new Request('GET', 'https://www.lidl.nl/x'))->status);
        $this->assertSame(302, $transport->send(new Request('GET', 'https://www.lidl.nl/x'))->status);
        $this->assertFalse($this->history[0]['options']['allow_redirects']);
        $this->assertFalse($this->history[0]['options']['http_errors']);
    }

    public function test_connection_failures_become_connection_exceptions_without_secrets(): void
    {
        $request = new PsrRequest('GET', 'https://www.lidl.nl/secret-path?token=abc');
        $transport = $this->transport(new MockHandler([new ConnectException('cURL error 6: could not resolve https://www.lidl.nl/secret-path?token=abc', $request)]));

        try {
            $transport->send(new Request('GET', 'https://www.lidl.nl/secret-path', ['x-apikey' => 'private-key-value']));
            $this->fail('Expected a connection exception.');
        } catch (ConnectionException $exception) {
            $this->assertStringNotContainsString('secret-path', $exception->getMessage());
            $this->assertStringNotContainsString('private-key-value', (string) $exception);
            $this->assertNotInstanceOf(Throwable::class, $exception->getPrevious());
        }
    }

    public function test_the_progress_callback_stops_transfers_that_exceed_the_limit(): void
    {
        $transport = $this->transport(new MockHandler([new PsrResponse(200, [], 'x')]));
        $transport->send(new Request('GET', 'https://www.lidl.nl/x'));

        $progress = $this->history[0]['options']['progress'];
        $progress(0, Response::MAX_BODY_BYTES);
        $progress(0, 10);

        $this->expectException(ResponseTooLargeException::class);

        $progress(0, Response::MAX_BODY_BYTES + 1);
    }

    public function test_a_transfer_aborted_by_the_limit_is_reported_as_too_large(): void
    {
        $request = new PsrRequest('GET', 'https://www.lidl.nl/x');
        $transport = $this->transport(new MockHandler([new RequestException('aborted', $request, null, new ResponseTooLargeException)]));

        $this->expectException(ResponseTooLargeException::class);

        $transport->send(new Request('GET', 'https://www.lidl.nl/x'));
    }

    public function test_the_default_client_is_created_when_none_is_given(): void
    {
        $this->assertInstanceOf(GuzzleTransport::class, new GuzzleTransport);
    }

    public function test_response_helpers(): void
    {
        $this->assertSame('x', (new Response(200, '', ['Content-TYPE' => 'x']))->header('content-type'));
        $this->assertSame('', (new Response(200))->header('missing'));
        $this->assertNull((new Response(200, 'not json'))->decoded());
        $this->assertSame(['a' => 1], Response::json(['a' => 1])->decoded());
        $this->assertSame('application/json', Response::json([])->header('content-type'));
        $this->assertSame('text/html; charset=utf-8', Response::html('<p>')->header('content-type'));
        $this->assertSame(404, Response::html('', 404)->status);
        $this->assertTrue((new Response(204))->successful());
        $this->assertFalse((new Response(301))->successful());
    }
}
