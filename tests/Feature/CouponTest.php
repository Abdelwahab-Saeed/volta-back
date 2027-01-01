<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Carbon\Carbon;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_validate_valid_coupon()
    {
        $coupon = Coupon::create([
            'code' => 'TEST10',
            'type' => 'percent',
            'value' => 10,
        ]);

        $user = \App\Models\User::factory()->create();
        $response = $this->actingAs($user)->postJson('/api/coupons/apply', [
            'code' => 'TEST10',
            'cart_total' => 100,
        ]);

        $response->assertStatus(200)
                 ->assertJson(['data' => ['discount_amount' => 10]]);
    }

    public function test_cannot_validate_expired_coupon()
    {
        $coupon = Coupon::create([
            'code' => 'EXPIRED',
            'type' => 'fixed',
            'value' => 10,
            'expires_at' => Carbon::yesterday(),
        ]);

        $user = \App\Models\User::factory()->create();
        $response = $this->actingAs($user)->postJson('/api/coupons/apply', [
            'code' => 'EXPIRED',
            'cart_total' => 100,
        ]);

        $response->assertStatus(422);
    }

    public function test_guest_can_apply_a_coupon_without_seeing_its_usage()
    {
        Coupon::create(['code' => 'GUEST10', 'type' => 'percent', 'value' => 10, 'max_uses' => 5]);

        $this->postJson('/api/coupons/apply', ['code' => 'GUEST10', 'cart_total' => 100])
            ->assertOk()
            ->assertJsonPath('data.discount_amount', 10)
            ->assertJsonPath('data.coupon.code', 'GUEST10')
            ->assertJsonMissingPath('data.coupon.times_used')
            ->assertJsonMissingPath('data.coupon.max_uses');
    }

    public function test_guest_can_use_the_same_coupon_on_several_orders()
    {
        $coupon = Coupon::create(['code' => 'GUEST10', 'type' => 'percent', 'value' => 10]);
        $product = Product::factory()->create(['price' => 10000, 'discount_price' => null, 'stock' => 10]);

        foreach ([1, 2] as $uses) {
            $this->postJson('/api/checkout', $this->order(['items' => [['product_id' => $product->id, 'quantity' => 1]]]))
                ->assertCreated();
            $this->assertEquals($uses, $coupon->fresh()->times_used);
        }

        $this->assertEquals([1000, 1000], Order::pluck('discount_amount')->all());
    }

    public function test_signed_in_customer_can_use_the_same_coupon_on_several_orders()
    {
        $coupon = Coupon::create(['code' => 'GUEST10', 'type' => 'percent', 'value' => 10]);
        $product = Product::factory()->create(['price' => 10000, 'discount_price' => null, 'stock' => 10]);
        $user = User::factory()->create();

        foreach ([1, 2] as $uses) {
            $this->actingAs($user)->postJson('/api/cart', ['product_id' => $product->id, 'quantity' => 1])->assertSuccessful();
            $this->postJson('/api/coupons/apply', ['code' => 'GUEST10', 'cart_total' => 100])->assertOk();
            $this->postJson('/api/checkout', $this->order())->assertCreated();
            $this->assertEquals($uses, $coupon->users()->count());
        }

        $this->assertEquals([1000, 1000], Order::pluck('discount_amount')->all());
    }

    public function test_total_usage_limit_still_applies_to_guests()
    {
        Coupon::create(['code' => 'GUEST10', 'type' => 'percent', 'value' => 10, 'max_uses' => 1, 'times_used' => 1]);

        $this->postJson('/api/coupons/apply', ['code' => 'GUEST10', 'cart_total' => 100])->assertStatus(422);
    }

    private function order(array $extra = []): array
    {
        return $extra + [
            'full_name' => 'Customer', 'phone_number' => '01000000000', 'city' => 'Cairo', 'state' => 'Cairo',
            'address_line' => 'Street 1', 'shipping_way' => 'home', 'payment_method' => 'cash', 'coupon_code' => 'GUEST10',
        ];
    }
}
