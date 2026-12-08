<?php

declare(strict_types=1);

namespace NiekNijland\Lidl\Tests\Unit;

use NiekNijland\Lidl\Tests\GoldenCases;
use PHPUnit\Framework\TestCase;

/**
 * The golden files are shared with the Go and Rust ports and must stay byte-identical. Regenerate them with
 * `composer golden` only for an intended change.
 */
final class GoldenTest extends TestCase
{
    public function test_every_golden_file_is_reproduced_byte_for_byte(): void
    {
        foreach (GoldenCases::all() as $name => $json) {
            $this->assertSame((string) file_get_contents(__DIR__.'/../../golden/'.$name), $json, $name);
        }
    }

    public function test_the_golden_set_is_complete_and_has_no_stray_files(): void
    {
        $this->assertSame(
            ['category-groenten-fruit.json', 'category-kaas-zuivel-eieren.json', 'category-nonfood.json', 'geocode.json', 'leaflet.json', 'offers.json', 'product-food.json', 'product-nonfood.json', 'store-page.json', 'store.json', 'stores-near.json'],
            array_values(array_diff(scandir(__DIR__.'/../../golden') ?: [], ['.', '..'])),
        );
    }

    public function test_golden_files_are_canonical_json(): void
    {
        foreach (array_keys(GoldenCases::all()) as $name) {
            $contents = (string) file_get_contents(__DIR__.'/../../golden/'.$name);

            $this->assertMatchesRegularExpression('/[}\]]\n\z/', $contents);
            $this->assertStringNotContainsString("\t", $contents);
            $this->assertStringNotContainsString('\\/', $contents);
            $this->assertStringNotContainsString('\\u', $contents);
        }
    }

    public function test_the_golden_cases_never_contain_a_store_api_key_shaped_secret(): void
    {
        foreach (GoldenCases::all() as $name => $json) {
            $this->assertStringNotContainsString('x-apikey', $json, $name);
            $this->assertStringNotContainsString('test-key-', $json, $name);
        }
    }
}
