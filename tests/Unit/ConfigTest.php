<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit;

use NiekNijland\Lidl\Config;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Lidl;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    use LidlAssertions;

    public function test_defaults(): void
    {
        $config = new Config;

        $this->assertSame('lidl-php/0.1.0 (+https://github.com/NiekNijland/lidl-php)', $config->userAgent);
        $this->assertSame(20, $config->timeout);
        $this->assertSame(5, $config->connectTimeout);
        $this->assertSame(2, $config->readAttempts);
        $this->assertSame(500, $config->requestInterval);
        $this->assertNull($config->storesApiKey);
        $this->assertSame('https://endpoints.leaflets.schwarz', $config->leafletsBaseUrl);
        $this->assertSame('https://live.api.schwarz', $config->storesBaseUrl);
        $this->assertSame('https://www.lidl.nl', $config->websiteBaseUrl);
        $this->assertSame('https://api.pdok.nl', $config->geocoderBaseUrl);
    }

    public function test_read_attempts_are_clamped_and_base_urls_lose_trailing_slashes(): void
    {
        $this->assertSame(1, (new Config(readAttempts: -4))->readAttempts);
        $this->assertSame(3, (new Config(readAttempts: 9))->readAttempts);
        $this->assertSame('http://localhost:8080', (new Config(websiteBaseUrl: 'http://localhost:8080//'))->websiteBaseUrl);
        $this->assertSame(0, (new Config(requestInterval: 0))->requestInterval);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'empty user agent' => [['userAgent' => '']];
        yield 'multi-line user agent' => [['userAgent' => "a\nb"]];
        yield 'timeout zero' => [['timeout' => 0]];
        yield 'connect timeout zero' => [['connectTimeout' => 0]];
        yield 'negative interval' => [['requestInterval' => -1]];
        yield 'huge interval' => [['requestInterval' => 60_001]];
        yield 'short key' => [['storesApiKey' => 'short']];
        yield 'key with a space' => [['storesApiKey' => 'abcdefgh ijkl']];
        yield 'key with a newline' => [['storesApiKey' => "abcdefghij\n"]];
        yield 'key too long' => [['storesApiKey' => str_repeat('a', 201)]];
        yield 'empty key' => [['storesApiKey' => '']];
        yield 'ftp base url' => [['leafletsBaseUrl' => 'ftp://example.test']];
        yield 'no host' => [['storesBaseUrl' => 'https://']];
        yield 'credentials in url' => [['websiteBaseUrl' => 'https://user:pass@example.test']];
        yield 'query in url' => [['geocoderBaseUrl' => 'https://example.test?x=1']];
        yield 'fragment in url' => [['websiteBaseUrl' => 'https://example.test#x']];
        yield 'space in url' => [['websiteBaseUrl' => 'https://exa mple.test']];
        yield 'not a url' => [['websiteBaseUrl' => 'nonsense']];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    #[DataProvider('invalidOptions')]
    public function test_invalid_values_fail_at_construction(array $options): void
    {
        $error = $this->assertLidlError(Reason::Configuration, static fn (): Config => new Config(...$options));

        $this->assertStringNotContainsString('abcdefgh', $error->getMessage());
    }

    public function test_the_client_exposes_its_resources(): void
    {
        $client = new Lidl;

        $this->assertSame($client->leaflets(), $client->leaflets());
        $this->assertNotSame($client->stores(), $client->catalogue());
        $this->assertNotNull($client->offers());
    }
}
