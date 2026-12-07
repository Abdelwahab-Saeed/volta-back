<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductOrderTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::factory()->create(['status' => true]);
    }

    private function product(string $name, ?int $order, int $price = 1000, string $created = '2026-01-01'): Product
    {
        return Product::factory()->create([
            'category_id' => $this->category->id,
            'name_en' => $name,
            'status' => true,
            'price' => $price,
            'product_order' => $order,
            'created_at' => $created,
        ]);
    }

    private function namesFrom(string $url): array
    {
        return collect($this->getJson($url, ['Accept-Language' => 'en'])->assertOk()->json('data.items'))
            ->pluck('name')->all();
    }

    public function test_storefront_lists_ordered_products_first_then_the_newest(): void
    {
        $this->product('old, no order', null, created: '2026-01-01');
        $this->product('second', 2);
        $this->product('new, no order', null, created: '2026-06-01');
        $this->product('first', 1);

        $this->assertSame(['first', 'second', 'new, no order', 'old, no order'], $this->namesFrom('/api/products'));
        // An unknown sort value falls back to the same order instead of failing.
        $this->assertSame(['first', 'second', 'new, no order', 'old, no order'], $this->namesFrom('/api/products?sort=order'));
    }

    public function test_price_sorts_still_work(): void
    {
        $this->product('cheap', 2, price: 500);
        $this->product('expensive', 1, price: 3000);
        $this->product('middle', null, price: 1500);

        $this->assertSame(['cheap', 'middle', 'expensive'], $this->namesFrom('/api/products?sort=asc'));
        $this->assertSame(['expensive', 'middle', 'cheap'], $this->namesFrom('/api/products?sort=desc'));
    }

    public function test_category_filter_keeps_the_order_and_pages_do_not_overlap(): void
    {
        $other = Category::factory()->create(['status' => true]);
        Product::factory()->create(['category_id' => $other->id, 'status' => true, 'product_order' => 0, 'name_en' => 'elsewhere']);

        foreach (range(1, 5) as $i) {
            $this->product("p{$i}", null);   // same order and same created_at: the id decides
        }
        $this->product('top', 1);

        $this->assertSame('top', $this->namesFrom("/api/products?category={$this->category->id}")[0]);

        $first = $this->namesFrom("/api/products?category={$this->category->id}&limit=3&page=1");
        $second = $this->namesFrom("/api/products?category={$this->category->id}&limit=3&page=2");
        $this->assertCount(6, array_unique([...$first, ...$second]));
        $this->assertNotContains('elsewhere', [...$first, ...$second]);
    }

    public function test_admin_sets_the_order_from_the_list(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product('item', null);

        $this->actingAs($admin)->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('name="product_order"', false)
            ->assertSee(route('admin.products.update-order', $product), false);

        $this->actingAs($admin)->from(route('admin.products.index', ['page' => 2]))
            ->put(route('admin.products.update-order', $product), ['product_order' => 3])
            ->assertRedirect(route('admin.products.index', ['page' => 2]))
            ->assertSessionHasNoErrors();
        $this->assertSame(3, $product->fresh()->product_order);

        // Clearing it puts the product back with the unordered ones.
        $this->actingAs($admin)->put(route('admin.products.update-order', $product), ['product_order' => '']);
        $this->assertNull($product->fresh()->product_order);

        $this->actingAs($admin)->put(route('admin.products.update-order', $product), ['product_order' => -1])
            ->assertSessionHasErrors('product_order');
        $this->actingAs($admin)->put(route('admin.products.update-order', $product), ['product_order' => 'first'])
            ->assertSessionHasErrors('product_order');
    }

    public function test_admin_sets_the_order_from_the_product_form(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.products.create'))
            ->assertOk()->assertSee('id="product_order"', false);

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'category_id' => $this->category->id,
            'name_ar' => 'منتج',
            'name_en' => 'Product',
            'description_ar' => 'وصف',
            'description_en' => 'Description',
            'price' => 100,
            'stock' => 5,
            'status' => 1,
            'product_order' => 4,
        ])->assertSessionHasNoErrors();

        $product = Product::where('name_en', 'Product')->firstOrFail();
        $this->assertSame(4, $product->product_order);

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'name_ar' => 'منتج',
            'name_en' => 'Product',
            'price' => 100,
            'status' => 1,
            'product_order' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $product->fresh()->product_order);
    }
}
