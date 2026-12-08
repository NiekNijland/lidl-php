<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Geocoding;

use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Tests\GoldenCases;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PdokGeocoderTest extends TestCase
{
    use LidlAssertions;

    public function test_the_real_fixture_gives_the_centroid_as_latitude_and_longitude(): void
    {
        $fake = new FakeLidl;
        $fake->transport->on(FakeLidl::GEOCODER_PATH, GoldenCases::jsonResponse('pdok-postcode-1012JS.json'));
        $fake->seedStores([]);

        $fake->client()->stores()->byPostalCode('1012JS');

        $this->assertStringContainsString('nearby=52.372911%2C4.894106%3A5', $fake->transport->requests()[1]->url);
    }

    public function test_a_seeded_geocode_is_used(): void
    {
        $fake = new FakeLidl;
        $fake->seedGeocode(51.5, -4.25);
        $fake->seedStores([]);

        $fake->client()->stores()->byPostalCode('5611AA');

        $this->assertStringContainsString('nearby=51.5%2C-4.25%3A5', $fake->transport->requests()[1]->url);
    }

    /**
     * @return iterable<string, array{0: array<array-key, mixed>|string, 1: Reason}>
     */
    public static function badAnswers(): iterable
    {
        yield 'no response key' => [['x' => 1], Reason::InvalidResponse];
        yield 'docs missing' => [['response' => ['numFound' => 1]], Reason::InvalidResponse];
        yield 'docs is an object' => [['response' => ['docs' => ['a' => 1]]], Reason::InvalidResponse];
        yield 'no docs' => [['response' => ['docs' => []]], Reason::NotFound];
        yield 'no centroid' => [['response' => ['docs' => [['type' => 'postcode']]]], Reason::NotFound];
        yield 'centroid is not a point' => [['response' => ['docs' => [['centroide_ll' => 'LINESTRING(1 2)']]]], Reason::NotFound];
        yield 'latitude out of range' => [['response' => ['docs' => [['centroide_ll' => 'POINT(4.9 95.0)']]]], Reason::NotFound];
        yield 'longitude out of range' => [['response' => ['docs' => [['centroide_ll' => 'POINT(190 52)']]]], Reason::NotFound];
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    #[DataProvider('badAnswers')]
    public function test_unusable_answers(array $body, Reason $reason): void
    {
        $fake = new FakeLidl;
        $fake->respond(FakeLidl::GEOCODER_PATH, $body);

        $this->assertLidlError($reason, static fn (): array => $fake->client()->stores()->byPostalCode('1012JS'));
    }
}
