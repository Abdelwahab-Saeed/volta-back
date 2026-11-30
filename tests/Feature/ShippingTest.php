<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Shipping = each product's shipping cost × quantity. There is no fixed fee: zero means free shipping.
 */
class ShippingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // checkout reports to Meta
    }

    private function product(int $shippingPounds, array $extra = []): Product
    {
        $category = Category::firstOrCreate(['name_ar' => 'C', 'name_en' => 'C']);

        return Product::create($extra + [
            'category_id' => $category->id, 'name_ar' => 'P', 'name_en' => 'P', 'price' => 10000,
            'shipping_cost' => $shippingPounds * 100, 'stock' => 100, 'status' => true,
        ]);
    }

    /** $items = [[product, quantity], ...] */
    private function guestCheckout(array $items, array $extra = [])
    {
        return $this->postJson('/api/checkout', $extra + [
            'full_name' => 'G', 'phone_number' => '1', 'city' => 'C', 'state' => 'S',
            'shipping_way' => 'home', 'payment_method' => 'cash',
            'items' => array_map(fn ($item) => ['product_id' => $item[0]->id, 'quantity' => $item[1]], $items),
        ]);
    }

    private function assertOrder($response, $shipping, $total): void
    {
        $response->assertCreated();
        $this->assertEquals($shipping, $response->json('data.shipping_cost'));
        $this->assertEquals($total, $response->json('data.total_amount'));
        $this->assertDatabaseHas('orders', ['shipping_cost' => $shipping * 100, 'total_amount' => $total * 100]);
    }

    public function test_order_of_products_without_shipping_cost_ships_free(): void
    {
        $this->assertOrder($this->guestCheckout([[$this->product(0), 2], [$this->product(0), 1]]), 0, 300);
    }

    public function test_shipping_is_product_cost_times_quantity(): void
    {
        $this->assertOrder($this->guestCheckout([[$this->product(50), 3]]), 150, 450);
    }

    public function test_free_product_adds_nothing_to_a_product_with_shipping(): void
    {
        $this->assertOrder($this->guestCheckout([[$this->product(50), 1], [$this->product(20), 2], [$this->product(0), 5]]), 90, 890);
    }

    public function test_expected_total_without_a_fixed_fee_is_accepted_and_the_old_one_is_refused(): void
    {
        $product = $this->product(0);

        $this->guestCheckout([[$product, 1]], ['expected_total' => 130])->assertStatus(409);
        $this->guestCheckout([[$product, 1]], ['expected_total' => 100])->assertCreated();
    }

    public function test_offer_shipping_follows_the_same_rule(): void
    {
        foreach ([[0, 0], [40, 120]] as [$productShipping, $expected]) {
            $offer = Offer::create(['name_ar' => 'ب', 'name_en' => 'B', 'type' => 'bundle', 'bundle_price' => 25000, 'is_active' => true]);
            $offer->products()->sync([$this->product($productShipping)->id => ['quantity' => 3]]);

            $quote = $this->getJson("/api/offers/{$offer->id}/quote")->assertOk();
            $this->assertEquals($expected, $quote->json('data.shipping_cost'));
            $this->assertEquals(250 + $expected, $quote->json('data.total'));
        }
    }

    public function test_admin_can_clear_the_shipping_cost_to_make_it_free(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product(50);

        $this->actingAs($admin)->put(route('admin.products.update', $product), ['shipping_cost' => ''])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $product->fresh()->shipping_cost);

        $this->actingAs($admin)->put(route('admin.products.update', $product), ['shipping_cost' => '12.50']);
        $this->assertSame(1250, $product->fresh()->shipping_cost);

        // A request without the field leaves it alone.
        $this->actingAs($admin)->put(route('admin.products.update', $product), ['stock' => 5]);
        $this->assertSame(1250, $product->fresh()->shipping_cost);

        $this->actingAs($admin)->post(route('admin.products.store'), [
            'category_id' => $product->category_id, 'name_ar' => 'جديد', 'name_en' => 'New', 'description_ar' => 'و', 'description_en' => 'd',
            'price' => 10, 'stock' => 1, 'shipping_cost' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, Product::where('name_en', 'New')->sole()->shipping_cost);
    }
}
