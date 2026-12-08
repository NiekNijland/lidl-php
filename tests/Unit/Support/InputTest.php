<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Support;

use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Support\Input;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InputTest extends TestCase
{
    use LidlAssertions;

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function hostilePaths(): iterable
    {
        yield 'empty' => [''];
        yield 'query string' => ['/h/groenten-fruit/h10071012?offset=48'];
        yield 'search query' => ['/h/groenten-fruit/h10071012?q=melk'];
        yield 'sort parameter' => ['/h/groenten-fruit/h10071012?sort=price'];
        yield 'fragment' => ['/h/groenten-fruit/h10071012#top'];
        yield 'trailing newline' => ["/h/groenten-fruit/h10071012\n"];
        yield 'trailing slash' => ['/h/groenten-fruit/h10071012/'];
        yield 'extra segment' => ['/h/groenten-fruit/h10071012/x'];
        yield 'upper case' => ['/h/Groenten-Fruit/h10071012'];
        yield 'upper case prefix' => ['/H/groenten-fruit/h10071012'];
        yield 'short id' => ['/h/groenten-fruit/h1007'];
        yield 'long id' => ['/h/groenten-fruit/h100710120000'];
        yield 'protocol relative' => ['//evil.example/h/groenten-fruit/h10071012'];
        yield 'other host' => ['https://evil.example/h/groenten-fruit/h10071012'];
        yield 'look-alike host' => ['https://www.lidl.nl.evil.example/h/groenten-fruit/h10071012'];
        yield 'http' => ['http://www.lidl.nl/h/groenten-fruit/h10071012'];
        yield 'port' => ['https://www.lidl.nl:8443/h/groenten-fruit/h10071012'];
        yield 'userinfo' => ['https://user@www.lidl.nl/h/groenten-fruit/h10071012'];
        yield 'userinfo in front of the host' => ['https://www.lidl.nl@evil.example/h/groenten-fruit/h10071012'];
        yield 'url with query' => ['https://www.lidl.nl/h/groenten-fruit/h10071012?offset=48'];
        yield 'no path' => ['https://www.lidl.nl'];
        yield 'search page' => ['/q/search?q=melk'];
        yield 'user api' => ['/user-api/profile'];
        yield 'dot dot' => ['/h/../user-api/h10071012'];
        yield 'encoded slash' => ['/h/a%2Fb/h10071012'];
        yield 'space' => ['/h/groenten fruit/h10071012'];
        yield 'backslash' => ['/h/groenten\\fruit/h10071012'];
        yield 'product path' => ['/p/avocado-ready-to-eat/p11150915'];
        yield 'store path' => ['/s/nl-NL/winkel/amsterdam/hemonylaan-25a/'];
    }

    #[DataProvider('hostilePaths')]
    public function test_hostile_category_paths_are_rejected(string $path): void
    {
        $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::categoryPath($path));
    }

    public function test_valid_category_paths_and_urls_are_normalised_to_the_path(): void
    {
        $this->assertSame('/h/groenten-fruit/h10071012', Input::categoryPath('/h/groenten-fruit/h10071012'));
        $this->assertSame('/h/groenten-fruit/h10071012', Input::categoryPath('https://www.lidl.nl/h/groenten-fruit/h10071012'));
        $this->assertSame('/h/a/h12345', Input::categoryPath('/h/a/h12345'));
        $this->assertSame('/h/a/h1234567890', Input::categoryPath('/h/a/h1234567890'));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function hostileProductPaths(): iterable
    {
        yield 'query' => ['/p/avocado-ready-to-eat/p11150915?id=1'];
        yield 'short id' => ['/p/avocado/p12345'];
        yield 'upper case' => ['/p/Avocado/p11150915'];
        yield 'category path' => ['/h/groenten-fruit/h10071012'];
        yield 'other host' => ['https://evil.example/p/avocado/p11150915'];
        yield 'trailing slash' => ['/p/avocado/p11150915/'];
        yield 'trailing newline' => ["/p/avocado/p11150915\n"];
        yield 'long slug' => ['/p/'.'a'.'b'.str_repeat('a', 150).'/p11150915'];
    }

    #[DataProvider('hostileProductPaths')]
    public function test_hostile_product_paths_are_rejected(string $path): void
    {
        $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::productPath($path));
    }

    public function test_valid_product_paths(): void
    {
        $this->assertSame('/p/avocado-ready-to-eat/p11150915', Input::productPath('https://www.lidl.nl/p/avocado-ready-to-eat/p11150915'));
        $this->assertSame('/p/a/p100395734', Input::productPath('/p/a/p100395734'));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function hostileStorePaths(): iterable
    {
        yield 'query' => ['/s/nl-NL/winkel/amsterdam/hemonylaan-25a/?x=1'];
        yield 'missing street' => ['/s/nl-NL/winkel/amsterdam/'];
        yield 'extra segment' => ['/s/nl-NL/winkel/amsterdam/hemonylaan-25a/x'];
        yield 'other locale' => ['/s/en-GB/winkel/amsterdam/hemonylaan-25a/'];
        yield 'upper case city' => ['/s/nl-NL/winkel/Amsterdam/hemonylaan-25a/'];
        yield 'sitemap' => ['/s/nl-NL/winkel/sitemap.xml'];
        yield 'other host' => ['https://evil.example/s/nl-NL/winkel/amsterdam/hemonylaan-25a/'];
        yield 'double slash' => ['/s/nl-NL/winkel//hemonylaan-25a/'];
    }

    #[DataProvider('hostileStorePaths')]
    public function test_hostile_store_page_paths_are_rejected(string $path): void
    {
        $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::storePagePath($path));
    }

    public function test_valid_store_page_paths(): void
    {
        $this->assertSame('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/', Input::storePagePath('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/'));
        $this->assertSame('/s/nl-NL/winkel/amsterdam/hemonylaan-25a', Input::storePagePath('/s/nl-NL/winkel/amsterdam/hemonylaan-25a'));
        $this->assertSame('/s/nl-NL/winkel/amsterdam/hemonylaan-25a/', Input::storePagePath('https://www.lidl.nl/s/nl-NL/winkel/amsterdam/hemonylaan-25a/'));
    }

    public function test_coordinates_radius_and_limit_bounds(): void
    {
        $this->assertSame(90.0, Input::latitude(90.0));
        $this->assertSame(-180.0, Input::longitude(-180.0));
        $this->assertSame(1, Input::radiusKm(1));
        $this->assertSame(50, Input::radiusKm(50));
        $this->assertSame(250, Input::limit(250));

        foreach ([90.1, -90.1, NAN, INF] as $latitude) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): float => Input::latitude($latitude));
        }

        foreach ([180.1, -180.1, NAN, -INF] as $longitude) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): float => Input::longitude($longitude));
        }

        foreach ([0, 51, -1] as $radius) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): int => Input::radiusKm($radius));
        }

        foreach ([0, 251] as $limit) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): int => Input::limit($limit));
        }
    }

    public function test_object_numbers(): void
    {
        $this->assertSame('NL00135', Input::objectNumber('NL00135'));

        foreach (['', 'nl00135', 'NL0013', 'NL001355', 'NL00135 ', "NL00135\n", 'DE00135', 'NL0013a'] as $value) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::objectNumber($value));
        }
    }

    public function test_slugs(): void
    {
        $this->assertSame('hah-wk50-2026', Input::slug('hah-wk50-2026'));
        $this->assertSame('a1b', Input::slug('a1b'));
        $this->assertSame(str_repeat('a', 80), Input::slug(str_repeat('a', 80)));

        foreach (['', 'ab', '-ab', 'HAH-wk50', 'a b c', 'a&b=c', '../x', 'a/b', "abc\n", str_repeat('a', 81), 'hah_wk50'] as $value) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::slug($value));
        }
    }

    public function test_postal_codes_are_normalised(): void
    {
        $this->assertSame('1012JS', Input::postalCode('1012 JS'));
        $this->assertSame('1012JS', Input::postalCode('1012js'));
        $this->assertSame('9999ZZ', Input::postalCode('9999 zz'));

        foreach (['', '0123 AB', '1012', '1012J', '1012  JS', '1012-JS', "1012JS\n", 'AB1012', '10123 JS'] as $value) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): string => Input::postalCode($value));
        }
    }

    public function test_category_lists(): void
    {
        $this->assertSame(['/h/a/h12345', '/h/b/h12346'], Input::categoryPaths(['/h/a/h12345', 'https://www.lidl.nl/h/b/h12346']));

        $many = array_map(static fn (int $i): string => '/h/a/h'.(10000 + $i), range(1, 21));
        $invalid = [[], $many, ['/h/a/h12345', '/h/a/h12345'], ['/h/a/h12345', 'https://www.lidl.nl/h/a/h12345'], [12345], ['x' => '/h/a/h12345'], ['/h/a/h12345?x=1']];

        foreach ($invalid as $list) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): array => Input::categoryPaths($list));
        }

        $this->assertCount(20, Input::categoryPaths(array_slice($many, 0, 20)));
    }
}
