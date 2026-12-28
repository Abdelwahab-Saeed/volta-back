<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\Product;
use App\Models\Category;
use App\Models\Order;

class GuestCheckoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test guest checkout flow.
     */
    public function test_guest_can_checkout_with_items_in_request(): void
    {
        // Create a category and product
        $category = Category::create([
            'name_ar' => 'Electronics',
            'name_en' => 'Electronics',
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'name_ar' => 'Test Product',
            'name_en' => 'Test Product',
            'description_ar' => 'Test Description',
            'description_en' => 'Test Description',
            'price' => 10000,
            'stock' => 10,
        ]);

        $data = [
            'full_name' => 'Guest User',
            'phone_number' => '1234567890',
            'phone_number_backup' => '0987654321',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'address_line' => '123 Main St',
            'shipping_way' => 'home',
            'payment_method' => 'cash',
            'notes' => 'Test Note',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ]
            ]
        ];

        $response = $this->postJson('/api/checkout', $data);

        $response->assertStatus(201)
            ->assertJsonPath('data.full_name', 'Guest User')
            ->assertJsonPath('data.total_amount', 200); // 100 * 2, free shipping

        // Verify order in database
        $this->assertDatabaseHas('orders', [
            'full_name' => 'Guest User',
            'user_id' => null,
            'subtotal' => 20000,
            'address_line' => '123 Main St',
        ]);

        // Verify stock deduction
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'stock' => 8,
        ]);
        
        // Verify order item created
        $order = Order::where('full_name', 'Guest User')->first();
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 10000,
        ]);
    }
    
    /**
     * Test invalid guest checkout request (missing items).
     */
    public function test_guest_cannot_checkout_without_items(): void
    {
        $data = [
            'full_name' => 'Guest User',
            'phone_number' => '1234567890',
            'city' => 'Cairo',
            'state' => 'Cairo',
            'shipping_way' => 'home',
            'payment_method' => 'cash',
            // Missing items
        ];

        $response = $this->postJson('/api/checkout', $data);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items']);
    }

    /**
     * Only cash on delivery is accepted for now.
     */
    public function test_checkout_rejects_payment_methods_other_than_cash(): void
    {
        foreach (['card', 'wallet', 'valu'] as $method) {
            $this->postJson('/api/checkout', [
                'full_name' => 'Guest User',
                'phone_number' => '1234567890',
                'city' => 'Cairo',
                'state' => 'Cairo',
                'shipping_way' => 'home',
                'payment_method' => $method,
            ])->assertStatus(422)->assertJsonValidationErrors(['payment_method']);
        }
    }

    public function test_guest_confirms_a_changed_total_and_a_retry_does_not_order_twice(): void
    {
        $product = Product::factory()->create(['price' => 10000, 'discount_price' => null, 'shipping_cost' => 0, 'stock' => 10, 'status' => true]);
        $order = fn (string $total) => $this->withHeaders(['Idempotency-Key' => 'cart-attempt-1'])->postJson('/api/checkout', [
            'full_name' => 'Guest User', 'phone_number' => '01000000000', 'city' => 'Cairo', 'state' => 'Cairo',
            'shipping_way' => 'home', 'payment_method' => 'cash', 'expected_total' => $total,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        // The guest cart still shows the old price: nothing is ordered, and the new totals come back
        $order('150.00')->assertStatus(409)
            ->assertJsonPath('errors.subtotal', 200)
            ->assertJsonPath('errors.discount_amount', 0)
            ->assertJsonPath('errors.shipping_cost', 0)
            ->assertJsonPath('errors.total_amount', 200);
        $this->assertDatabaseCount('orders', 0);

        $first = $order('200.00')->assertCreated();
        $order('200.00')->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(8, (int) $product->fresh()->stock);
    }
}
