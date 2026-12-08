<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Testing;

use LogicException;
use NiekNijland\Lidl\Data\Leaflet;
use NiekNijland\Lidl\Exception\LidlException;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\ConnectionException;
use NiekNijland\Lidl\Http\Request;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Testing\FakeClock;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\FakeTransport;
use NiekNijland\Lidl\Testing\LeafletFactory;
use NiekNijland\Lidl\Testing\StoreFactory;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\TestCase;

final class FakeLidlTest extends TestCase
{
    use LidlAssertions;

    public function test_a_seeded_leaflet_is_read_through_the_client(): void
    {
        $fake = new FakeLidl(now: 1_796_731_200);
        $fake->seedLeaflet(LeafletFactory::flyer(title: 'Folder'));

        $leaflet = $fake->client()->leaflets()->current();

        $this->assertSame('Folder', $leaflet->title);
        $this->assertSame('https://endpoints.leaflets.schwarz/v4/flyer?flyer_identifier=hah-wk50-2026', $fake->transport->urls()[0]);
    }

    public function test_a_missing_leaflet_is_not_found(): void
    {
        $fake = new FakeLidl;
        $fake->seedMissingLeaflet();

        $this->assertLidlError(Reason::NotFound, static fn (): Leaflet => $fake->client()->leaflets()->get('hah-wk50-2026'));
    }

    public function test_store_items_carry_the_given_values(): void
    {
        $item = StoreFactory::item('NL00002', 'Zwolle', 52.5, 6.08, 4.2);

        $this->assertSame('NL00002', $item['objectNumber']);
        $this->assertSame('Zwolle', $item['storeName']);
        $this->assertSame(4.2, $item['distance']);
    }

    public function test_the_fake_transport_routes_queues_and_records(): void
    {
        $transport = new FakeTransport;
        $transport->on('/a', Response::json(['a' => 1]));
        $transport->always('/b', static fn (Request $request): Response => Response::json(['url' => $request->url]));
        $transport->always('/c', new ConnectionException);

        $this->assertSame(['a' => 1], json_decode($transport->send(new Request('GET', 'https://x.test/a?x=1'))->body, true));
        $this->assertSame(['url' => 'https://x.test/b'], json_decode($transport->send(new Request('GET', 'https://x.test/b'))->body, true));
        $this->assertSame(['url' => 'https://x.test/b'], json_decode($transport->send(new Request('GET', 'https://x.test/b'))->body, true));
        $transport->queue(Response::json(['q' => 1]));
        $this->assertSame(['q' => 1], json_decode($transport->send(new Request('GET', 'https://x.test/anything'))->body, true));

        $this->assertCount(4, $transport->requests());
        $this->assertCount(1, $transport->requestsTo('/a'));
        $this->assertSame('/b', FakeTransport::path($transport->requests()[1]));
        $this->assertSame('', FakeTransport::path(new Request('GET', 'http:///')));
        $this->assertCount(4, $transport->urls());

        $this->expectException(ConnectionException::class);
        $transport->send(new Request('GET', 'https://x.test/c'));
    }

    public function test_the_fake_transport_fails_loudly_without_a_response(): void
    {
        $this->expectException(LogicException::class);

        (new FakeTransport)->send(new Request('GET', 'https://x.test/none'));
    }

    public function test_the_fake_clock_records_sleeps_and_moves_time(): void
    {
        $clock = new FakeClock(100);

        $clock->sleepMilliseconds(250);
        $clock->advanceMilliseconds(1000);

        $this->assertSame(101_250, $clock->nowMilliseconds());
        $this->assertSame(101, $clock->now());
        $this->assertSame([250], $clock->sleeps());

        $clock->setNow(5);

        $this->assertSame(5_000, $clock->nowMilliseconds());
    }

    public function test_errors_are_typed(): void
    {
        $error = LidlException::accessDenied(403);

        $this->assertSame(Reason::AccessDenied, $error->reason);
        $this->assertSame(403, $error->status);
        $this->assertStringContainsString(LidlException::ACCESS_DENIED_HINT, $error->getMessage());
        $this->assertNull($error->getPrevious());
    }

    public function test_request_debug_output_hides_headers(): void
    {
        $request = new Request('GET', 'https://x.test/', ['x-apikey' => 'secret-key-value']);

        $this->assertStringNotContainsString('secret-key-value', print_r($request, true));
        $this->assertSame('secret-key-value', $request->header('X-ApiKey'));
        $this->assertNull($request->header('missing'));
    }
}
