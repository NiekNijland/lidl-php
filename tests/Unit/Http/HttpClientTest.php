<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Http;

use Closure;
use NiekNijland\Lidl\Data\CategoryPage;
use NiekNijland\Lidl\Data\Leaflet;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\Request;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Http\ResponseTooLargeException;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\LeafletFactory;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\TileFactory;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

final class HttpClientTest extends TestCase
{
    use LidlAssertions;

    private const string CATEGORY = '/h/groenten-fruit/h10071012';

    private function leafletOk(): Response
    {
        return Response::json(['success' => true, 'flyer' => LeafletFactory::flyer()]);
    }

    public function test_api_requests_are_plain_gets_with_an_honest_user_agent_and_no_cookies(): void
    {
        $fake = new FakeLidl;
        $fake->seedLeaflet(LeafletFactory::flyer());

        $fake->client()->leaflets()->get('hah-wk50-2026');

        $request = $fake->transport->requests()[0];
        $this->assertSame('GET', $request->method);
        $this->assertSame('https://endpoints.leaflets.schwarz/v4/flyer?flyer_identifier=hah-wk50-2026', $request->url);
        $this->assertSame('application/json', $request->header('Accept'));
        $this->assertSame('lidl-php/0.1.0 (+https://github.com/NiekNijland/lidl-php)', $request->header('User-Agent'));
        $this->assertNull($request->header('Cookie'));
        $this->assertNull($request->header('Authorization'));
        $this->assertSame(20, $request->timeout);
        $this->assertSame(5, $request->connectTimeout);
    }

    public function test_page_requests_ask_for_html(): void
    {
        $fake = new FakeLidl(options: ['userAgent' => 'my-app/1.0', 'timeout' => 9, 'connectTimeout' => 2]);
        $fake->seedPage(PageFactory::category('Groente', []));

        $fake->client()->catalogue()->category(self::CATEGORY);

        $request = $fake->transport->requests()[0];
        $this->assertSame('https://www.lidl.nl/h/groenten-fruit/h10071012', $request->url);
        $this->assertSame('text/html', $request->header('Accept'));
        $this->assertSame('my-app/1.0', $request->header('User-Agent'));
        $this->assertSame(9, $request->timeout);
        $this->assertSame(2, $request->connectTimeout);
    }

    public function test_requests_are_spaced_across_hosts_with_the_exact_sleep_sequence(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue($this->leafletOk(), Response::html(PageFactory::category('A', [])), $this->leafletOk());

        $fake->client()->leaflets()->get('hah-wk50-2026');
        $fake->client()->catalogue()->category(self::CATEGORY);
        $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame([500, 500], $fake->clock->sleeps());
    }

    public function test_the_interval_can_be_disabled_or_changed(): void
    {
        $off = new FakeLidl(options: ['requestInterval' => 0]);
        $off->transport->queue($this->leafletOk(), $this->leafletOk());
        $off->client()->leaflets()->get('hah-wk50-2026');
        $off->client()->leaflets()->get('hah-wk50-2026');
        $this->assertSame([], $off->clock->sleeps());

        $custom = new FakeLidl(options: ['requestInterval' => 1200]);
        $custom->transport->queue($this->leafletOk(), $this->leafletOk());
        $custom->client()->leaflets()->get('hah-wk50-2026');
        $custom->client()->leaflets()->get('hah-wk50-2026');
        $this->assertSame([1200], $custom->clock->sleeps());
    }

    public function test_time_spent_in_a_request_counts_towards_the_interval(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(
            $this->leafletOk(),
            function () use ($fake): Response {
                $fake->clock->advanceMilliseconds(200);

                return $this->leafletOk();
            },
            $this->leafletOk(),
        );

        for ($i = 0; $i < 3; $i++) {
            $fake->client()->leaflets()->get('hah-wk50-2026');
        }

        $this->assertSame([500, 500], $fake->clock->sleeps());
        $fake->clock->advanceMilliseconds(5000);
        $fake->transport->queue($this->leafletOk());
        $fake->client()->leaflets()->get('hah-wk50-2026');
        $this->assertSame([500, 500], $fake->clock->sleeps());
    }

    public function test_connection_errors_are_retried_after_250_ms_times_the_attempt(): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 3, 'requestInterval' => 0]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new ConnectionException, new ConnectionException, $this->leafletOk());

        $this->assertInstanceOf(Leaflet::class, $fake->client()->leaflets()->get('hah-wk50-2026'));
        $this->assertSame([250, 500], $fake->clock->sleeps());
        $this->assertCount(3, $fake->transport->requests());
    }

    public function test_retry_delays_count_towards_the_request_interval(): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 3]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new ConnectionException, new Response(503, '', ['Retry-After' => '2']), $this->leafletOk());

        $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame([250, 250, 2000], $fake->clock->sleeps());
    }

    public function test_exhausted_connection_errors_fail_with_the_connection_reason(): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new ConnectionException, new ConnectionException);

        $error = $this->assertLidlError(Reason::Connection, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame('Cannot reach Lidl. Check connectivity before trying again.', $error->getMessage());
        $this->assertSame([250], $fake->clock->sleeps());
    }

    public function test_read_attempts_are_clamped_between_one_and_three(): void
    {
        $one = new FakeLidl(options: ['readAttempts' => 0, 'requestInterval' => 0]);
        $one->transport->always(FakeLidl::LEAFLET_PATH, new ConnectionException);
        $this->assertLidlError(Reason::Connection, static fn (): Leaflet => $one->client()->leaflets()->get('hah-wk50-2026'));
        $this->assertCount(1, $one->transport->requests());

        $three = new FakeLidl(options: ['readAttempts' => 9, 'requestInterval' => 0]);
        $three->transport->always(FakeLidl::LEAFLET_PATH, new ConnectionException);
        $this->assertLidlError(Reason::Connection, static fn (): Leaflet => $three->client()->leaflets()->get('hah-wk50-2026'));
        $this->assertCount(3, $three->transport->requests());
        $this->assertSame([250, 500], $three->clock->sleeps());
    }

    public function test_transient_statuses_are_retried_with_the_retry_after_rule(): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 3, 'requestInterval' => 0]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(503), new Response(429, '', ['Retry-After' => '2']), $this->leafletOk());

        $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame([1000, 2000], $fake->clock->sleeps());
    }

    public function test_retry_after_may_be_an_http_date_measured_with_the_clock(): void
    {
        $fake = new FakeLidl(gmmktime(12, 0, 0, 9, 14, 2026), ['requestInterval' => 0]);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(503, '', ['Retry-After' => 'Mon, 14 Sep 2026 12:00:02 GMT']), $this->leafletOk());

        $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame([2000], $fake->clock->sleeps());
    }

    public function test_a_long_retry_after_is_returned_and_never_slept(): void
    {
        foreach ([429 => Reason::RateLimited, 503 => Reason::Upstream] as $status => $reason) {
            $fake = new FakeLidl;
            $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response($status, '', ['Retry-After' => '3']));

            $error = $this->assertLidlError($reason, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

            $this->assertSame(3, $error->retryAfter);
            $this->assertSame($status, $error->status);
            $this->assertSame([], $fake->clock->sleeps());
            $this->assertCount(1, $fake->transport->requests());
        }
    }

    public function test_statuses_that_keep_failing_stop_after_the_attempts(): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        $fake->transport->always(FakeLidl::LEAFLET_PATH, new Response(500, 'secret body'));

        $error = $this->assertLidlError(Reason::Upstream, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame('Lidl request failed (HTTP 500).', $error->getMessage());
        $this->assertCount(2, $fake->transport->requests());
        $this->assertSame([1000], $fake->clock->sleeps());
    }

    public function test_access_denied_is_never_retried_and_says_bypassing_is_not_supported(): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 3]);
        $fake->transport->always(FakeLidl::LEAFLET_PATH, new Response(403, 'blocked'));

        $error = $this->assertLidlError(Reason::AccessDenied, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame('Lidl denied the request (HTTP 403). Bypassing bot protection is not supported.', $error->getMessage());
        $this->assertSame(403, $error->status);
        $this->assertCount(1, $fake->transport->requests());
        $this->assertSame([], $fake->clock->sleeps());
    }

    /**
     * @return iterable<string, array{0: Response, 1: Reason, 2: int}>
     */
    public static function statusMappings(): iterable
    {
        yield '401 is not authentication here' => [new Response(401), Reason::Upstream, 401];
        yield '400' => [new Response(400, '{"success":false}'), Reason::Upstream, 400];
        yield '404' => [new Response(404), Reason::NotFound, 404];
        yield '302 redirect' => [new Response(302, '', ['Location' => 'https://evil.example/']), Reason::Redirect, 302];
        yield '301 redirect' => [new Response(301), Reason::Redirect, 301];
        yield '418' => [new Response(418), Reason::Upstream, 418];
    }

    #[DataProvider('statusMappings')]
    public function test_api_status_mapping(Response $response, Reason $reason, int $status): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        $fake->transport->always(FakeLidl::LEAFLET_PATH, $response);

        $error = $this->assertLidlError($reason, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame($status, $error->status);
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_api_redirects_are_never_followed(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(302, '', ['Location' => 'https://endpoints.leaflets.schwarz/v4/flyer?flyer_identifier=other']), $this->leafletOk());

        $error = $this->assertLidlError(Reason::Redirect, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertSame('Lidl redirected an API request. Redirects are not followed.', $error->getMessage());
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_json_endpoints_that_answer_with_other_content_are_access_denied(): void
    {
        foreach ([Response::html('<title>Just a moment...</title>'), new Response(200, '{}', ['content-type' => 'text/plain']), new Response(200, '{}')] as $response) {
            $fake = new FakeLidl;
            $fake->transport->on(FakeLidl::LEAFLET_PATH, $response);

            $error = $this->assertLidlError(Reason::AccessDenied, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

            $this->assertSame('Lidl returned a challenge or unexpected content (HTTP 200). Bypassing bot protection is not supported.', $error->getMessage());
            $this->assertCount(1, $fake->transport->requests());
        }
    }

    public function test_json_content_types_with_parameters_are_accepted(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(200, '{"success":true,"flyer":{"id":"x"}}', ['Content-Type' => 'application/json;charset=UTF-8']));

        $this->assertSame('x', $fake->client()->leaflets()->get('hah-wk50-2026')->id);
    }

    public function test_malformed_json_bodies_are_invalid_responses(): void
    {
        foreach (['not json', '', '[1,2]', '"text"', 'null', '123'] as $body) {
            $fake = new FakeLidl;
            $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(200, $body, ['content-type' => 'application/json']));

            $this->assertLidlError(Reason::InvalidResponse, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));
        }
    }

    public function test_oversized_bodies_are_invalid_responses_and_never_retried(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(200, str_repeat('a', Response::MAX_BODY_BYTES + 1), ['content-type' => 'application/json']));
        $error = $this->assertLidlError(Reason::InvalidResponse, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));
        $this->assertSame('The Lidl response is too large.', $error->getMessage());

        $page = new FakeLidl;
        $page->transport->queue(Response::html(str_repeat('a', Response::MAX_BODY_BYTES + 1)));
        $this->assertLidlError(Reason::InvalidResponse, static fn (): CategoryPage => $page->client()->catalogue()->category(self::CATEGORY));

        $stopped = new FakeLidl;
        $stopped->transport->on(FakeLidl::LEAFLET_PATH, new ResponseTooLargeException, $this->leafletOk());
        $this->assertLidlError(Reason::InvalidResponse, static fn (): Leaflet => $stopped->client()->leaflets()->get('hah-wk50-2026'));
        $this->assertCount(1, $stopped->transport->requests());
    }

    public function test_a_body_of_exactly_the_limit_is_accepted(): void
    {
        $fake = new FakeLidl;
        $padding = str_repeat(' ', Response::MAX_BODY_BYTES - 40);
        $fake->transport->on(FakeLidl::LEAFLET_PATH, new Response(200, '{"success":true,"flyer":{"id":"x"}}'.$padding, ['content-type' => 'application/json']));

        $this->assertSame('x', $fake->client()->leaflets()->get('hah-wk50-2026')->id);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function challengePages(): iterable
    {
        yield 'cloudflare title' => ['<html><head><title>Just a moment...</title></head><body></body></html>'];
        yield 'access denied title' => ['<html><head><title>Access Denied</title></head></html>'];
        yield 'mixed case' => ['<html><body><h1>ACCESS DENIED</h1></body></html>'];
        yield 'captcha in the body' => ['<html><body><div class="g-recaptcha">Solve the CAPTCHA</div></body></html>'];
        yield 'robot question' => ['<html><body><p>Are you a robot?</p></body></html>'];
        yield 'script then visible text' => ['<html><body><script>var a = 1;</script><p>Please wait, just a moment</p></body></html>'];
    }

    #[DataProvider('challengePages')]
    public function test_bot_challenges_on_html_responses_are_access_denied_and_not_retried(string $html): void
    {
        $fake = new FakeLidl(options: ['readAttempts' => 3]);
        $fake->transport->queue(Response::html($html), Response::html('<title>ok</title>'));

        $error = $this->assertLidlError(Reason::AccessDenied, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $this->assertStringContainsString('Bypassing bot protection is not supported.', $error->getMessage());
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_a_captcha_site_key_in_an_inline_script_is_not_a_challenge(): void
    {
        $html = '<html><head><title>Groente</title><script>window.cfg={friendlyCaptchaSitekey:"X"}</script><style>.captcha{}</style></head><body><h1>Groente</h1></body></html>';
        $fake = new FakeLidl;
        $fake->seedPage($html);

        $this->assertSame('Groente', $fake->client()->catalogue()->category(self::CATEGORY)->title);
    }

    public function test_pages_with_another_content_type_are_access_denied(): void
    {
        foreach ([new Response(200, '<html></html>', ['content-type' => 'application/json']), new Response(200, '<html></html>')] as $response) {
            $fake = new FakeLidl;
            $fake->transport->queue($response);

            $this->assertLidlError(Reason::AccessDenied, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));
        }
    }

    /**
     * @return iterable<string, array{0: Closure(): Response}>
     */
    public static function followedRedirects(): iterable
    {
        yield 'absolute slug fix' => [static fn (): Response => new Response(301, '', ['Location' => 'https://www.lidl.nl/h/groenten-en-fruit/h10071012'])];
        yield 'relative slug fix' => [static fn (): Response => new Response(302, '', ['Location' => '/h/groenten-en-fruit/h10071012'])];
        yield '308' => [static fn (): Response => new Response(308, '', ['Location' => '/h/groenten-en-fruit/h10071012'])];
    }

    /**
     * @param  Closure(): Response  $redirect
     */
    #[DataProvider('followedRedirects')]
    public function test_page_redirects_to_a_corrected_slug_are_followed(Closure $redirect): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue($redirect(), Response::html(PageFactory::category('Groente', [TileFactory::tile(1, 'A', 1.0)])));

        $page = $fake->client()->catalogue()->category(self::CATEGORY);

        $this->assertCount(1, $page->items);
        $this->assertSame('https://www.lidl.nl/h/groenten-fruit/h10071012', $page->url);
        $this->assertSame('https://www.lidl.nl/h/groenten-en-fruit/h10071012', $fake->transport->requests()[1]->url);
        $this->assertSame([500], $fake->clock->sleeps());
    }

    public function test_two_redirects_are_followed_and_a_third_is_not(): void
    {
        $hop = static fn (string $slug): Response => new Response(301, '', ['Location' => '/h/'.$slug.'/h10071012']);

        $two = new FakeLidl;
        $two->transport->queue($hop('b-b'), $hop('c-c'), Response::html(PageFactory::category('Done', [])));
        $this->assertSame('Done', $two->client()->catalogue()->category(self::CATEGORY)->title);

        $three = new FakeLidl;
        $three->transport->queue($hop('b-b'), $hop('c-c'), $hop('d-d'), Response::html(PageFactory::category('Done', [])));
        $error = $this->assertLidlError(Reason::Redirect, static fn (): CategoryPage => $three->client()->catalogue()->category(self::CATEGORY));
        $this->assertSame('Lidl returned too many redirects.', $error->getMessage());
        $this->assertCount(3, $three->transport->requests());
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function refusedRedirectTargets(): iterable
    {
        yield 'other host' => ['https://evil.example/h/groenten-fruit/h10071012'];
        yield 'look-alike host' => ['https://www.lidl.nl.evil.example/h/groenten-fruit/h10071012'];
        yield 'http' => ['http://www.lidl.nl/h/groenten-fruit/h10071012'];
        yield 'port' => ['https://www.lidl.nl:8443/h/groenten-fruit/h10071012'];
        yield 'userinfo' => ['https://user:pw@www.lidl.nl/h/groenten-fruit/h10071012'];
        yield 'query' => ['https://www.lidl.nl/h/groenten-fruit/h10071012?offset=48'];
        yield 'relative query' => ['/h/groenten-fruit/h10071012?offset=48'];
        yield 'fragment' => ['https://www.lidl.nl/h/groenten-fruit/h10071012#x'];
        yield 'other path' => ['https://www.lidl.nl/user-api/profile'];
        yield 'product path' => ['/p/avocado/p11150915'];
        yield 'search' => ['https://www.lidl.nl/q/search?q=melk'];
        yield 'protocol relative' => ['//www.lidl.nl/h/groenten-fruit/h10071012'];
        yield 'relative without slash' => ['h/groenten-fruit/h10071012'];
        yield 'empty' => [''];
        yield 'with a space' => ['https://www.lidl.nl/h/groenten fruit/h10071012'];
        yield 'with a backslash' => ['https://www.lidl.nl/h/groenten\\fruit/h10071012'];
    }

    #[DataProvider('refusedRedirectTargets')]
    public function test_other_redirect_targets_are_refused_without_following_them(string $location): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(new Response(302, '', ['Location' => $location]), Response::html(PageFactory::category('Never', [])));

        $error = $this->assertLidlError(Reason::Redirect, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $this->assertSame('Lidl redirected to an unexpected location.', $error->getMessage());
        $this->assertCount(1, $fake->transport->requests());
    }

    public function test_a_redirect_without_a_location_is_refused(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(new Response(302));

        $this->assertLidlError(Reason::Redirect, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));
    }

    public function test_redirect_targets_must_match_the_pattern_of_the_requested_kind(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(new Response(302, '', ['Location' => '/h/groenten-fruit/h10071012']));

        $this->assertLidlError(Reason::Redirect, static fn (): mixed => $fake->client()->catalogue()->product('/p/avocado-ready-to-eat/p11150915'));
    }

    public function test_a_redirect_to_a_missing_page_is_not_found(): void
    {
        $fake = new FakeLidl;
        $fake->transport->queue(new Response(301, '', ['Location' => '/h/other/h10096153']), Response::html('<title>Pagina niet gevonden</title>', 404));

        $error = $this->assertLidlError(Reason::NotFound, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

        $this->assertSame('Page not found.', $error->getMessage());
    }

    public function test_page_failures_are_mapped_like_api_failures(): void
    {
        foreach ([[403, Reason::AccessDenied], [429, Reason::RateLimited], [500, Reason::Upstream], [401, Reason::Upstream]] as [$status, $reason]) {
            $fake = new FakeLidl(options: ['readAttempts' => 1]);
            $fake->transport->queue(Response::html('<title>x</title>', $status));

            $error = $this->assertLidlError($reason, static fn (): CategoryPage => $fake->client()->catalogue()->category(self::CATEGORY));

            $this->assertSame($status, $error->status);
        }
    }

    public function test_requests_can_only_reach_the_configured_hosts(): void
    {
        $fake = new FakeLidl(options: ['websiteBaseUrl' => 'http://localhost:8080/', 'leafletsBaseUrl' => 'http://localhost:8081']);
        $fake->seedPage(PageFactory::category('A', []));
        $fake->seedLeaflet(LeafletFactory::flyer());

        $fake->client()->catalogue()->category(self::CATEGORY);
        $fake->client()->leaflets()->get('hah-wk50-2026');

        $this->assertSame(['http://localhost:8080/h/groenten-fruit/h10071012', 'http://localhost:8081/v4/flyer?flyer_identifier=hah-wk50-2026'], $fake->transport->urls());
    }

    public function test_redirects_on_a_custom_origin_stay_on_that_origin(): void
    {
        $fake = new FakeLidl(options: ['websiteBaseUrl' => 'http://localhost:8080']);
        $fake->transport->queue(new Response(301, '', ['Location' => 'http://localhost:8080/h/x-y/h10071012']), Response::html(PageFactory::category('A', [])));

        $this->assertSame('A', $fake->client()->catalogue()->category(self::CATEGORY)->title);

        $other = new FakeLidl(options: ['websiteBaseUrl' => 'http://localhost:8080']);
        $other->transport->queue(new Response(301, '', ['Location' => 'https://www.lidl.nl/h/x-y/h10071012']));
        $this->assertLidlError(Reason::Redirect, static fn (): CategoryPage => $other->client()->catalogue()->category(self::CATEGORY));
    }

    public function test_exceptions_carry_no_previous_exception_and_requests_hide_headers(): void
    {
        $fake = new FakeLidl;
        $fake->transport->always(FakeLidl::LEAFLET_PATH, new ConnectionException('boom https://secret.example'));

        $error = $this->assertLidlError(Reason::Connection, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));

        $this->assertNotInstanceOf(Throwable::class, $error->getPrevious());
        $this->assertStringNotContainsString('secret.example', $error->getMessage());

        $request = new Request('GET', 'https://x.test/', ['x-apikey' => 'super-secret-value']);
        $this->assertStringNotContainsString('super-secret-value', print_r($request, true));
        $this->assertSame('super-secret-value', $request->header('X-ApiKey'));
        $this->assertNull($request->header('missing'));
    }

    public function test_lidl_exceptions_expose_reason_status_and_retry_after(): void
    {
        $error = new LidlException(Reason::RateLimited, 'm', 429, 7);

        $this->assertSame('rate_limited', $error->reason->value);
        $this->assertSame(429, $error->status);
        $this->assertSame(7, $error->retryAfter);
        $this->assertSame('Lidl returned an unexpected response shape. The upstream contract may have changed.', LidlException::malformed()->getMessage());
        $this->assertSame('The Lidl page layout changed.', LidlException::layoutChanged()->getMessage());
    }
}
