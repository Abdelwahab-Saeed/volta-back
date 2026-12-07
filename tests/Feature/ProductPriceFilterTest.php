<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The storefront's price slider and price sorts work on the price after discount (the card price). */
class ProductPriceFilterTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::factory()->create(['status' => true]);

        // name => [price, discount price] in pounds; final prices 900, 1500, 2950, 3000
        foreach ([
            'discounted' => [1200, 900],
            'plain' => [1500, 0],
            'big discount' => [3500, 2950],
            'three thousand' => [3000, 0],
        ] as $name => [$price, $discount]) {
            Product::factory()->create([
                'category_id' => $this->category->id,
                'name_en' => $name,
                'status' => true,
                'price' => $price * 100,      // the model holds piasters
                'discount_price' => $discount * 100,
            ]);
        }
    }

    private function fetch(string $query)
    {
        return $this->getJson("/api/products?{$query}", ['Accept-Language' => 'en'])->assertOk();
    }

    private function names(string $query): array
    {
        return collect($this->fetch($query)->json('data.items'))->pluck('name')->all();
    }

    public function test_sorts_by_the_price_after_discount(): void
    {
        $this->assertSame(['discounted', 'plain', 'big discount', 'three thousand'], $this->names('sort=asc'));
        $this->assertSame(['three thousand', 'big discount', 'plain', 'discounted'], $this->names('sort=desc'));
    }

    public function test_filters_by_the_price_after_discount(): void
    {
        // The 1,200 product costs 900 after discount, so it is under 1,000.
        $this->assertSame(['discounted'], $this->names('sort=asc&max_price=1000'));
        // The 3,500 product costs 2,950, inside 2,000 - 2,990.
        $this->assertSame(['big discount'], $this->names('sort=asc&min_price=2000&max_price=2990'));
        // Junk values are ignored instead of failing.
        $this->assertCount(4, $this->names('min_price=abc'));
    }

    public function test_returns_the_price_range_of_the_other_filters(): void
    {
        $this->fetch('')->assertJsonPath('data.price_range', ['min' => 900, 'max' => 3000]);

        // The price filter itself does not shrink the range, so the slider keeps its ends.
        $this->fetch('min_price=2000')->assertJsonPath('data.price_range', ['min' => 900, 'max' => 3000]);

        // Search and category do.
        $this->fetch('search=plain')->assertJsonPath('data.price_range', ['min' => 1500, 'max' => 1500]);

        $empty = Category::factory()->create(['status' => true]);
        $this->fetch("category={$empty->id}")->assertJsonPath('data.price_range', null);
    }

    public function test_range_rounds_outwards_to_whole_pounds(): void
    {
        Product::factory()->create([
            'category_id' => $this->category->id,
            'status' => true,
            'price' => 9950,         // 99.50 pounds
            'discount_price' => 0,
        ]);
        Product::factory()->create([
            'category_id' => $this->category->id,
            'status' => true,
            'price' => 400025,       // 4,000.25 pounds
            'discount_price' => 0,
        ]);

        $this->fetch('')->assertJsonPath('data.price_range', ['min' => 99, 'max' => 4001]);
    }
}
