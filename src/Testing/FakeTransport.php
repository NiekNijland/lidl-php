<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Testing;

use Closure;
use LogicException;
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\Request;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Http\ResponseTooLargeException;
use NiekNijland\Lidl\Http\TransportInterface;

/**
 * Scripted transport: responses are queued per path (or globally) and every request is recorded. A request without
 * a scripted response fails loudly instead of reaching the network.
 */
final class FakeTransport implements TransportInterface
{
    /** @var list<Request> */
    private array $requests = [];

    /** @var list<Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)> */
    private array $queue = [];

    /** @var array<string, list<Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)>> */
    private array $routes = [];

    /** @var array<string, Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)> */
    private array $fixed = [];

    /**
     * Queues responses for any path, consumed in order.
     *
     * @param  Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)  ...$responses
     */
    public function queue(Response|ConnectionException|ResponseTooLargeException|Closure ...$responses): self
    {
        foreach ($responses as $response) {
            $this->queue[] = $response;
        }

        return $this;
    }

    /**
     * Queues responses for one path (for example /v4/flyer), consumed in order and preferred over queue().
     *
     * @param  Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)  ...$responses
     */
    public function on(string $path, Response|ConnectionException|ResponseTooLargeException|Closure ...$responses): self
    {
        foreach ($responses as $response) {
            $this->routes[$path][] = $response;
        }

        return $this;
    }

    /**
     * Answers every request to a path with the same response once its queue is empty.
     *
     * @param  Response|ConnectionException|ResponseTooLargeException|Closure(Request): (Response|ConnectionException|ResponseTooLargeException)  $response
     */
    public function always(string $path, Response|ConnectionException|ResponseTooLargeException|Closure $response): self
    {
        $this->fixed[$path] = $response;

        return $this;
    }

    public function send(Request $request): Response
    {
        $this->requests[] = $request;
        $path = self::path($request);

        $next = null;
        if (isset($this->routes[$path]) && $this->routes[$path] !== []) {
            $next = array_shift($this->routes[$path]);
        } elseif ($this->queue !== []) {
            $next = array_shift($this->queue);
        } elseif (isset($this->fixed[$path])) {
            $next = $this->fixed[$path];
        }

        if ($next === null) {
            throw new LogicException('FakeTransport has no response for '.$request->method.' '.$path.'.');
        }

        if ($next instanceof Closure) {
            $next = $next($request);
        }

        if ($next instanceof ConnectionException || $next instanceof ResponseTooLargeException) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return list<Request>
     */
    public function requests(): array
    {
        return $this->requests;
    }

    /**
     * @return list<Request>
     */
    public function requestsTo(string $path): array
    {
        return array_values(array_filter($this->requests, static fn (Request $request): bool => self::path($request) === $path));
    }

    /**
     * @return list<string>
     */
    public function urls(): array
    {
        return array_map(static fn (Request $request): string => $request->url, $this->requests);
    }

    public static function path(Request $request): string
    {
        $path = parse_url($request->url, PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
