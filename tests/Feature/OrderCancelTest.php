<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderCanceller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderCancelTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private Product $gift;

    private function order(User $user): Order
    {
        $this->product = Product::factory()->create(['stock' => 8]);
        $this->gift = Product::factory()->create(['stock' => 4]);
        $order = Order::create([
            'user_id' => $user->id, 'full_name' => 'Customer', 'phone_number' => '01000000000',
            'city' => 'Cairo', 'state' => 'Cairo', 'shipping_way' => 'home', 'status' => 'pending',
            'payment_method' => 'cash', 'subtotal' => 20000, 'shipping_cost' => 0, 'discount_amount' => 0, 'total_amount' => 20000,
        ]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->product->id, 'quantity' => 2, 'price' => 10000, 'total' => 20000]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->gift->id, 'quantity' => 1, 'price' => 0, 'total' => 0]);

        return $order;
    }

    private function assertStock(int $product, int $gift): void
    {
        $this->assertSame([$product, $gift], [(int) $this->product->fresh()->stock, (int) $this->gift->fresh()->stock]);
    }

    public function test_customer_cancel_restores_stock_once(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user);

        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonCount(2, 'data.items');
        $this->assertStock(10, 5);

        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")->assertStatus(422);
        $this->assertStock(10, 5);
    }

    public function test_customer_cannot_cancel_an_order_already_on_its_way(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user);
        $order->update(['status' => 'shipped']);

        $this->actingAs($user)->postJson("/api/orders/{$order->id}/cancel")->assertStatus(422);
        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertStock(8, 4);
    }

    public function test_admin_cancel_restores_stock_once_from_dashboard_and_api(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = $this->order(User::factory()->create());

        $this->actingAs($admin)->put(route('admin.orders.update', $order), ['status' => 'processing'])->assertRedirect();
        $this->assertStock(8, 4);
        $this->actingAs($admin)->put(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertRedirect();
        $this->assertStock(10, 5);
        $this->actingAs($admin)->patchJson("/api/orders/{$order->id}/status", ['status' => 'cancelled'])->assertOk();
        $this->assertStock(10, 5);
    }

    public function test_a_stale_copy_of_the_order_does_not_restore_stock_again(): void
    {
        $order = $this->order(User::factory()->create());
        $stale = Order::find($order->id);

        app(OrderCanceller::class)->changeStatus($order, 'cancelled');
        app(OrderCanceller::class)->changeStatus($stale, 'cancelled');

        $this->assertStock(10, 5);
        $this->assertSame('cancelled', $stale->status);
    }

    public function test_cancelling_restores_the_stock_of_a_deleted_product(): void
    {
        $order = $this->order(User::factory()->create());
        $this->product->delete();

        app(OrderCanceller::class)->changeStatus($order, 'cancelled');

        $this->assertSame(10, (int) Product::withTrashed()->find($this->product->id)->stock);
    }
}
