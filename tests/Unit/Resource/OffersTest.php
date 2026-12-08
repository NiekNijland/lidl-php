<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit\Resource;

use NiekNijland\Lidl\Data\Offer;
use NiekNijland\Lidl\Exception\Reason;
use NiekNijland\Lidl\Http\Response;
use NiekNijland\Lidl\Resource\Offers;
use NiekNijland\Lidl\Testing\FakeLidl;
use NiekNijland\Lidl\Testing\PageFactory;
use NiekNijland\Lidl\Testing\TileFactory;
use NiekNijland\Lidl\Tests\LidlAssertions;
use PHPUnit\Framework\TestCase;

final class OffersTest extends TestCase
{
    use LidlAssertions;

    private const string FIRST = '/h/groenten-fruit/h10071012';

    private const string SECOND = '/h/kaas-zuivel-eieren/h10095761';

    public function test_offers_split_lidl_plus_markdown_and_plain_items(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('A', [
            TileFactory::tile(1, 'Plain', 1.0),
            TileFactory::tile(2, 'Plus', 2.0, 1.5, null, '-25%'),
            TileFactory::tile(3, 'Markdown', 3.0, null, 4.0),
            TileFactory::tile(4, 'Both', 3.0, 2.0, 4.0, ''),
            TileFactory::tile(5, 'Higher old price', 3.0, null, 2.0),
        ]));

        $offers = $fake->client()->offers()->current([self::FIRST]);

        $this->assertSame([2, 3, 4], array_map(static fn (Offer $offer): int => $offer->id, $offers));
        $this->assertSame(Offer::KIND_LIDL_PLUS, $offers[0]->kind);
        $this->assertSame(150, $offers[0]->priceCents);
        $this->assertSame(200, $offers[0]->previousPriceCents);
        $this->assertSame(25, $offers[0]->discountPercent);
        $this->assertSame(self::FIRST, $offers[0]->categoryPath);
        $this->assertSame('2026-12-13T22:59:59Z', $offers[0]->validUntil);
        $this->assertSame(Offer::KIND_MARKDOWN, $offers[1]->kind);
        $this->assertSame(300, $offers[1]->priceCents);
        $this->assertSame(400, $offers[1]->previousPriceCents);
        $this->assertSame(25, $offers[1]->discountPercent);
        $this->assertNull($offers[1]->validFrom);
        $this->assertSame(Offer::KIND_LIDL_PLUS, $offers[2]->kind);
        $this->assertSame(200, $offers[2]->priceCents);
        $this->assertSame(300, $offers[2]->previousPriceCents);
        $this->assertSame(33, $offers[2]->discountPercent);
    }

    public function test_a_zero_regular_price_gives_no_computed_percentage(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('A', [TileFactory::tile(1, 'Free', 0.0, 0.5, null, '')]));

        $this->assertNull($fake->client()->offers()->current([self::FIRST])[0]->discountPercent);
    }

    public function test_categories_are_fetched_in_order_and_the_first_category_wins_duplicates(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('A', [TileFactory::tile(1, 'One', 1.0, 0.5)]));
        $fake->seedPage(PageFactory::category('B', [TileFactory::tile(1, 'One again', 1.0, 0.4), TileFactory::tile(2, 'Two', 1.0, 0.5)]));

        $offers = $fake->client()->offers()->current([self::FIRST, 'https://www.lidl.nl'.self::SECOND]);

        $this->assertSame(['One', 'Two'], array_map(static fn (Offer $offer): string => $offer->title, $offers));
        $this->assertSame([self::FIRST, self::SECOND], array_map(static fn (Offer $offer): string => $offer->categoryPath, $offers));
        $this->assertSame(['https://www.lidl.nl'.self::FIRST, 'https://www.lidl.nl'.self::SECOND], $fake->transport->urls());
        $this->assertSame([500], $fake->clock->sleeps());
    }

    public function test_the_default_categories_are_fetched_when_none_are_given(): void
    {
        $fake = new FakeLidl(options: ['requestInterval' => 0]);
        foreach (Offers::DEFAULT_CATEGORIES as $unused) {
            $fake->seedPage(PageFactory::category('X', []));
        }

        $this->assertSame([], $fake->client()->offers()->current());

        $this->assertCount(14, $fake->transport->requests());
        $this->assertSame(array_map(static fn (string $path): string => 'https://www.lidl.nl'.$path, Offers::DEFAULT_CATEGORIES), $fake->transport->urls());
    }

    public function test_the_default_categories_are_valid_distinct_paths(): void
    {
        $this->assertCount(14, array_unique(Offers::DEFAULT_CATEGORIES));
        foreach (Offers::DEFAULT_CATEGORIES as $path) {
            $this->assertMatchesRegularExpression('~^/h/[a-z0-9-]{1,100}/h[0-9]{5,10}$~D', $path);
        }
    }

    public function test_invalid_category_lists_fail_before_any_io(): void
    {
        $fake = new FakeLidl;

        foreach ([[], [self::FIRST, self::FIRST], ['/h/a/h1'], [5], ['a' => self::FIRST], array_fill(0, 21, self::FIRST)] as $categories) {
            $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->offers()->current($categories));
        }

        $paths = [];
        for ($i = 0; $i < 21; $i++) {
            $paths[] = '/h/cat-'.$i.'/h'.(10000 + $i);
        }
        $this->assertLidlError(Reason::InvalidArgument, static fn (): array => $fake->client()->offers()->current($paths));

        $this->assertSame([], $fake->transport->requests());
    }

    public function test_a_failing_category_fails_the_whole_call(): void
    {
        $fake = new FakeLidl;
        $fake->seedPage(PageFactory::category('A', [TileFactory::tile(1, 'One', 1.0, 0.5)]));
        $fake->transport->queue(new Response(404, '', ['content-type' => 'text/html']));

        $this->assertLidlError(Reason::NotFound, static fn (): array => $fake->client()->offers()->current([self::FIRST, self::SECOND]));
    }
}
