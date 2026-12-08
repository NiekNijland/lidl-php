<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Http;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Lidl;
use NiekNijland\Lidl\Testing\FakeClock;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\FakeTransport;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\StoreFactory;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\TestCase;
use Throwable;

final class StoreKeyTest extends TestCase
{
    use LidlAssertions;

    /** Fake keys: 32 alphanumeric characters, like the shape the real key has. */
    private const string DISCOVERED = 'fake00discovered00key0000000000a';

    private const string ROTATED = 'fake00rotated0000key00000000000b';

    private const string INDEX = '/s/nl-NL/winkel/';

    private const string SCRIPT = '/s/storesearch-frontend/26_23_4/entry/index.js';

    private function indexPage(string $version = '26_23_4'): Response
    {
        return Response::html('<html><head><link href="/s/storesearch-frontend/'.$version.'/base.css"></head></html>');
    }

    private function script(string $key = self::DISCOVERED): Response
    {
        return new Response(200, 'const e={headers:{`x-apikey`,`'.$key.'`,"Content-Type":"application/json"}};', ['content-type' => 'text/javascript']);
    }

    private function unauthorized(): Response
    {
        return new Response(401, GoldenCases::fixture('stores-error-401.json'), ['content-type' => 'application/json']);
    }

    private function discovering(): FakeLidl
    {
        return new FakeLidl(options: ['storesApiKey' => null]);
    }

    public function test_the_key_is_discovered_from_the_public_javascript_and_cached(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage());
        $fake->transport->on(self::SCRIPT, $this->script());
        $fake->transport->on(FakeLidl::STORES_PATH, Response::json(['items' => []]), Response::json(['items' => []]));

        $fake->client()->stores()->near(52.0, 4.0);
        $fake->client()->stores()->near(52.1, 4.1);

        $this->assertSame([
            'https://www.lidl.nl/s/nl-NL/winkel/',
            'https://www.lidl.nl/s/storesearch-frontend/26_23_4/entry/index.js',
            'https://live.api.schwarz/odj/stores-api/v2/myapi/stores-frontend/stores?limit=10&offset=0&country_code=NL&type=STORE&expand=GENERAL_HOURS&nearby=52%2C4%3A5',
            'https://live.api.schwarz/odj/stores-api/v2/myapi/stores-frontend/stores?limit=10&offset=0&country_code=NL&type=STORE&expand=GENERAL_HOURS&nearby=52.1%2C4.1%3A5',
        ], $fake->transport->urls());
        $this->assertSame(self::DISCOVERED, $fake->transport->requests()[2]->header('x-apikey'));
        $this->assertSame(self::DISCOVERED, $fake->transport->requests()[3]->header('x-apikey'));
        $this->assertSame('text/html', $fake->transport->requests()[0]->header('Accept'));
        $this->assertSame('text/javascript', $fake->transport->requests()[1]->header('Accept'));
        $this->assertSame([500, 500, 500], $fake->clock->sleeps());
    }

    public function test_a_supplied_key_is_used_as_is_and_nothing_is_discovered(): void
    {
        $fake = new FakeLidl;
        $fake->seedStores([]);

        $fake->client()->stores()->near(52.0, 4.0);

        $this->assertCount(1, $fake->transport->requests());
        $this->assertSame(FakeLidl::FAKE_STORES_API_KEY, $fake->transport->requests()[0]->header('x-apikey'));
    }

    public function test_discovery_only_runs_for_store_calls_that_need_a_key(): void
    {
        $fake = $this->discovering();
        $fake->seedLeaflet(['id' => 'x']);
        $fake->seedPage('<title>x</title><h1>x</h1>');
        $fake->seedPage(PageFactory::store());
        $fake->seedPage(PageFactory::product());

        $fake->client()->leaflets()->get('hah-wk50-2026');
        $fake->client()->catalogue()->category('/h/groenten-fruit/h10071012');
        $fake->client()->stores()->page('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/');
        $fake->client()->catalogue()->product('/p/avocado-ready-to-eat/p11150915');

        $this->assertCount(4, $fake->transport->requests());
        $this->assertSame([], array_filter($fake->transport->urls(), static fn (string $url): bool => str_contains($url, 'storesearch') || str_ends_with($url, '/winkel/')));
    }

    public function test_a_rejected_discovered_key_is_forgotten_rediscovered_and_the_call_retried_once(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage(), $this->indexPage());
        $fake->transport->on(self::SCRIPT, $this->script(), $this->script(self::ROTATED));
        $fake->transport->on(FakeLidl::STORES_PATH, $this->unauthorized(), Response::json(['items' => [StoreFactory::item()]]));

        $stores = $fake->client()->stores()->near(52.0, 4.0);

        $this->assertCount(1, $stores);
        $requests = $fake->transport->requests();
        $this->assertCount(6, $requests);
        $this->assertSame(self::DISCOVERED, $requests[2]->header('x-apikey'));
        $this->assertSame(self::ROTATED, $requests[5]->header('x-apikey'));

        $fake->transport->on(FakeLidl::STORES_PATH, Response::json(['items' => []]));
        $fake->client()->stores()->near(52.0, 4.0);
        $this->assertSame(self::ROTATED, $fake->transport->requests()[6]->header('x-apikey'));
    }

    public function test_a_key_that_is_still_rejected_after_rediscovery_is_unavailable(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage(), $this->indexPage());
        $fake->transport->on(self::SCRIPT, $this->script(), $this->script(self::ROTATED));
        $fake->transport->on(FakeLidl::STORES_PATH, $this->unauthorized(), $this->unauthorized());

        $error = $this->assertLidlError(Reason::KeyUnavailable, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));

        $this->assertSame('The Lidl store API key was rejected after rediscovery. Supply stores_api_key.', $error->getMessage());
        $this->assertSame(401, $error->status);
        $this->assertCount(6, $fake->transport->requests());
        $this->assertStringNotContainsString(self::DISCOVERED, (string) $error);
        $this->assertStringNotContainsString(self::ROTATED, (string) $error);
    }

    public function test_a_401_on_a_supplied_key_is_an_authentication_error_without_rediscovery(): void
    {
        $fake = new FakeLidl;
        $fake->transport->always(FakeLidl::STORES_PATH, $this->unauthorized());

        $error = $this->assertLidlError(Reason::Authentication, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));

        $this->assertSame('Lidl rejected the supplied store API key.', $error->getMessage());
        $this->assertSame(401, $error->status);
        $this->assertCount(1, $fake->transport->requests());
        $this->assertStringNotContainsString(FakeLidl::FAKE_STORES_API_KEY, (string) $error);
    }

    public function test_a_401_without_the_key_marker_is_a_plain_upstream_error(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage());
        $fake->transport->on(self::SCRIPT, $this->script());
        $fake->transport->on(FakeLidl::STORES_PATH, new Response(401, '{"errorResponse":{"info":"Other"}}', ['content-type' => 'application/json']));

        $error = $this->assertLidlError(Reason::Upstream, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));

        $this->assertSame(401, $error->status);
        $this->assertCount(3, $fake->transport->requests());
    }

    public function test_discovery_fails_with_key_unavailable_when_a_step_finds_nothing(): void
    {
        $steps = [
            'no version in the index page' => [Response::html('<html>nothing</html>'), null],
            'a version in the wrong shape' => [Response::html('storesearch-frontend/26.23.4/'), null],
            'no key in the script' => [$this->indexPage(), new Response(200, 'x-apikey is mentioned but no value follows', ['content-type' => 'text/javascript'])],
            'a key that is too short' => [$this->indexPage(), $this->script('tooshort')],
            'a key with other characters' => [$this->indexPage(), $this->script('fake00discovered00key-000000000a')],
            'the index page is gone' => [Response::html('', 404), null],
            'the script is gone' => [$this->indexPage(), new Response(404)],
        ];

        foreach ($steps as $name => [$index, $script]) {
            $fake = $this->discovering();
            $fake->transport->on(self::INDEX, $index);
            $fake->transport->on(self::SCRIPT, $script ?? new Response(500));

            $error = $this->assertLidlError(Reason::KeyUnavailable, static fn (): array => $fake->client()->stores()->near(52.0, 4.0));

            $this->assertSame('The Lidl store API key could not be found. Supply stores_api_key.', $error->getMessage(), $name);
            $this->assertNotContains(FakeLidl::STORES_PATH, array_map(FakeTransport::path(...), $fake->transport->requests()), $name);
        }
    }

    public function test_other_discovery_failures_keep_their_own_reason(): void
    {
        $blocked = $this->discovering();
        $blocked->transport->on(self::INDEX, new Response(403, '<html></html>', ['content-type' => 'text/html']));
        $error = $this->assertLidlError(Reason::AccessDenied, static fn (): array => $blocked->client()->stores()->near(52.0, 4.0));
        $this->assertStringContainsString('Bypassing bot protection is not supported.', $error->getMessage());

        $down = $this->discovering();
        $down->transport->always(self::INDEX, new ConnectionException);
        $this->assertLidlError(Reason::Connection, static fn (): array => $down->client()->stores()->near(52.0, 4.0));

        $wrongType = $this->discovering();
        $wrongType->transport->on(self::INDEX, $this->indexPage());
        $wrongType->transport->on(self::SCRIPT, Response::html('<html></html>'));
        $this->assertLidlError(Reason::AccessDenied, static fn (): array => $wrongType->client()->stores()->near(52.0, 4.0));
    }

    public function test_the_script_may_redirect_only_within_its_own_pattern(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage());
        $fake->transport->on(self::SCRIPT, new Response(302, '', ['Location' => '/s/storesearch-frontend/26_24_0/entry/index.js']));
        $fake->transport->on('/s/storesearch-frontend/26_24_0/entry/index.js', $this->script(self::ROTATED));
        $fake->transport->on(FakeLidl::STORES_PATH, Response::json(['items' => []]));

        $fake->client()->stores()->near(52.0, 4.0);

        $this->assertSame(self::ROTATED, $fake->transport->requests()[3]->header('x-apikey'));

        $evil = $this->discovering();
        $evil->transport->on(self::INDEX, $this->indexPage());
        $evil->transport->on(self::SCRIPT, new Response(302, '', ['Location' => 'https://evil.example/entry/index.js']));
        $this->assertLidlError(Reason::Redirect, static fn (): array => $evil->client()->stores()->near(52.0, 4.0));
    }

    public function test_the_key_never_appears_in_debug_output_or_error_text(): void
    {
        $key = 'k3y-'.str_repeat('s', 28);
        $transport = (new FakeTransport)->always(FakeLidl::STORES_PATH, new Response(500, 'oops'));
        $client = new Lidl(new Config(requestInterval: 0, storesApiKey: $key, transport: $transport, clock: new FakeClock));

        try {
            $client->stores()->near(52.0, 4.0);
            $this->fail('Expected an error.');
        } catch (Throwable $error) {
            $this->assertStringNotContainsString($key, $error->getMessage());
            $this->assertStringNotContainsString($key, $error->getTraceAsString());
            $this->assertStringNotContainsString($key, (string) $error);
        }

        $this->assertStringNotContainsString($key, print_r($client, true));
        $this->assertStringNotContainsString($key, print_r(new Config(storesApiKey: $key), true));
        $this->assertStringNotContainsString($key, print_r($transport->requests(), true));
        ob_start();
        var_dump($client, new Config(storesApiKey: $key), $transport->requests()[0]);
        $dump = (string) ob_get_clean();
        $this->assertStringNotContainsString($key, $dump);
        $this->assertStringContainsString('[redacted]', $dump);
    }

    public function test_a_discovered_key_is_never_printed_either(): void
    {
        $fake = $this->discovering();
        $fake->transport->on(self::INDEX, $this->indexPage());
        $fake->transport->on(self::SCRIPT, $this->script());
        $fake->transport->on(FakeLidl::STORES_PATH, Response::json(['items' => []]));
        $fake->client()->stores()->near(52.0, 4.0);

        $this->assertStringNotContainsString(self::DISCOVERED, print_r($fake->client(), true));
        ob_start();
        var_dump($fake->client());
        $this->assertStringNotContainsString(self::DISCOVERED, (string) ob_get_clean());
        $this->assertStringContainsString('[redacted]', print_r($fake->client(), true));
    }

    public function test_the_fixtures_and_goldens_do_not_contain_a_store_key_shape_next_to_x_apikey(): void
    {
        foreach (glob(__DIR__.'/../../Fixtures/*') ?: [] as $file) {
            $this->assertDoesNotMatchRegularExpression('/x-apikey`,`[A-Za-z0-9]{32}/', (string) file_get_contents($file), $file);
        }

        foreach (glob(__DIR__.'/../../../golden/*') ?: [] as $file) {
            $this->assertStringNotContainsString('apikey', strtolower((string) file_get_contents($file)), $file);
        }
    }
}
