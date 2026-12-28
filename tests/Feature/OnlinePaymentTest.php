<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Paymob\PaymobClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Product $product;
    private int $transactionId = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paymob' => [
            'enabled' => true, 'secret_key' => 'sk_test', 'public_key' => 'pk_test', 'hmac_secret' => 'hmac', 'api_key' => null,
            'card_integration_id' => '11', 'wallet_integration_id' => '22', 'webhook_url' => null,
        ], 'services.meta' => ['pixel_id' => 'pixel', 'access_token' => 'token'], 'app.frontend_url' => 'https://shop.test', 'app.url' => 'https://api.test']);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->product = Product::factory()->create(['price' => 10000, 'discount_price' => null, 'shipping_cost' => 0, 'stock' => 10, 'status' => true]);
        $this->fakePaymob();
    }

    private function fakePaymob(array $more = []): void
    {
        Http::preventStrayRequests();
        Http::fake($more + [
            'accept.paymob.com/v1/intention/' => fn () => Http::response(['id' => 'pi_1', 'client_secret' => 'secret-' . Str::random(5), 'payment_methods' => [['integration_id' => 11], ['integration_id' => 22]]], 201),
            'graph.facebook.com/*' => Http::response(),
        ]);
    }

    private function checkout(array $data = [], string $key = 'attempt-1', ?User $user = null): TestResponse
    {
        if ($user) {
            $this->actingAs($user);
        }

        return $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/checkout', $data + [
            'full_name' => 'سارة محمد علي', 'phone_number' => '01000000000', 'city' => 'Cairo', 'state' => 'Cairo',
            'shipping_way' => 'home', 'payment_method' => 'online',
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        ]);
    }

    private function transaction(string $reference, array $changes = []): array
    {
        return array_replace([
            'id' => ++$this->transactionId, 'pending' => false, 'amount_cents' => 20000, 'success' => true, 'is_auth' => false,
            'is_capture' => false, 'is_standalone_payment' => true, 'is_voided' => false, 'is_refunded' => false, 'is_3d_secure' => true,
            'integration_id' => 11, 'has_parent_transaction' => false, 'created_at' => '2026-12-28T22:49:19.086033', 'currency' => 'EGP',
            'error_occured' => false, 'owner' => 5, 'order' => ['id' => 77, 'merchant_order_id' => $reference],
            'source_data' => ['pan' => '2346', 'type' => 'card', 'sub_type' => 'MasterCard'],
        ], $changes);
    }

    private function paymobSends(array $transaction, ?string $hmac = null): TestResponse
    {
        $hmac ??= app(PaymobClient::class)->sign($transaction);

        return $this->postJson("/api/payments/paymob/webhook?hmac={$hmac}", ['type' => 'TRANSACTION', 'obj' => $transaction]);
    }

    private function assertOrder(string $status, string $payment, int $stock): void
    {
        $order = Order::latest('id')->first();
        $this->assertSame([$status, $payment, $stock], [$order->status, $order->payment_status, (int) $this->product->fresh()->stock]);
    }

    private function purchasesSent(): int
    {
        return Http::recorded(fn ($request) => str_contains($request->url(), 'graph.facebook.com'))->count();
    }

    // ── placing ────────────────────────────────────────────────────────

    public function test_online_order_waits_for_payment_and_sends_the_customer_to_paymob(): void
    {
        $response = $this->checkout()->assertCreated()
            ->assertJsonPath('data.payment_status', 'awaiting');

        $reference = $response->json('data.payment.reference');
        $this->assertStringStartsWith('https://eg.checkout.paymob.com/?publicKey=pk_test&clientSecret=secret-', $response->json('data.payment.checkout_url'));
        $this->assertOrder('pending', 'awaiting', 8);

        Http::assertSent(fn ($request) => $request->url() === 'https://accept.paymob.com/v1/intention/'
            && $request->hasHeader('Authorization', 'Token sk_test')
            && $request['amount'] === 20000 && $request['payment_methods'] === [11, 22]
            && $request['special_reference'] === $reference
            && $request['billing_data'] === ['first_name' => 'سارة', 'last_name' => 'محمد علي', 'phone_number' => '01000000000']
            && $request['redirection_url'] === "https://shop.test/payment/result?ref={$reference}"
            && $request['notification_url'] === 'https://api.test/api/payments/paymob/webhook');

        // Not a real order yet
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->purchasesSent());
    }

    public function test_retried_checkout_gets_the_same_order_and_page(): void
    {
        $first = $this->checkout()->assertCreated();
        $again = $this->checkout()->assertOk();

        $this->assertSame($first->json('data.payment'), $again->json('data.payment'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_online_is_refused_when_switched_off_and_cash_is_unchanged(): void
    {
        config(['services.paymob.enabled' => false]);
        $this->getJson('/api/settings')->assertOk()->assertJsonPath('online_payment', false);
        $this->checkout()->assertStatus(422)->assertJsonValidationErrors('payment_method');

        $this->checkout(['payment_method' => 'cash'])->assertCreated()
            ->assertJsonPath('data.payment_status', 'cod')->assertJsonMissingPath('data.payment');
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(1, $this->purchasesSent());

        config(['services.paymob.enabled' => true]);
        $this->getJson('/api/settings')->assertJsonPath('online_payment', true);
    }

    public function test_paymob_being_down_keeps_the_order_for_another_try(): void
    {
        $down = true;
        Http::swap(new \Illuminate\Http\Client\Factory());
        $this->fakePaymob(['accept.paymob.com/v1/intention/' => function () use (&$down) {
            return $down ? Http::response('oops', 500) : Http::response(['id' => 'pi', 'client_secret' => 's', 'payment_methods' => []], 201);
        }]);

        $payment = $this->checkout()->assertCreated()->json('data.payment');
        $this->assertNull($payment['checkout_url']);
        $this->postJson("/api/payments/{$payment['reference']}/retry")->assertStatus(503);

        $down = false;
        $this->assertNotNull($this->postJson("/api/payments/{$payment['reference']}/retry")->assertOk()->json('data.checkout_url'));
        $this->assertDatabaseCount('orders', 1);
        $this->assertOrder('pending', 'awaiting', 8);
    }

    public function test_offer_can_be_paid_online(): void
    {
        $offer = Offer::create(['name_ar' => 'باقة', 'name_en' => 'Bundle', 'type' => 'bundle', 'bundle_price' => 15000, 'status' => true, 'is_active' => true]);
        $offer->products()->attach($this->product->id, ['quantity' => 2]);
        $total = $this->getJson("/api/offers/{$offer->id}/quote")->assertOk()->json('data.total');

        $response = $this->postJson('/api/checkout/offer', [
            'full_name' => 'Sara', 'phone_number' => '01000000000', 'city' => 'Cairo', 'state' => 'Cairo', 'shipping_way' => 'home',
            'payment_method' => 'online', 'offer_id' => $offer->id, 'sets' => 1, 'expected_total' => $total,
        ])->assertCreated();

        $this->paymobSends($this->transaction($response->json('data.payment.reference'), ['amount_cents' => 15000]))->assertOk();
        $this->assertOrder('pending', 'paid', 8);
    }

    public function test_order_fully_covered_by_a_coupon_has_nothing_to_pay_online(): void
    {
        Coupon::create(['code' => 'FREE', 'type' => 'percent', 'value' => 100]);
        $this->checkout(['coupon_code' => 'FREE'])->assertStatus(422);
        $this->assertDatabaseCount('orders', 0);
    }

    // ── paying ─────────────────────────────────────────────────────────

    public function test_signed_callback_confirms_the_order_once(): void
    {
        $this->withHeaders(['User-Agent' => 'Customer browser']);
        $reference = $this->checkout()->json('data.payment.reference');
        $transaction = $this->transaction($reference);

        $this->withHeaders(['User-Agent' => 'Paymob']);
        $this->paymobSends($transaction)->assertOk();
        $this->paymobSends($transaction)->assertOk();

        $this->assertOrder('pending', 'paid', 8);
        $this->assertDatabaseHas('payments', ['reference' => $reference, 'status' => 'paid', 'transaction_id' => $transaction['id'], 'source_type' => 'card', 'client' => null]);
        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(1, $this->admin->notifications()->count());
        $this->assertSame(1, $this->purchasesSent());
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com')
            && $request['data'][0]['user_data']['client_user_agent'] === 'Customer browser');

        $this->getJson("/api/payments/{$reference}")->assertOk()->assertExactJson(['success' => true, 'message' => null, 'data' => [
            'order_id' => Order::first()->id, 'payment_status' => 'paid', 'declined' => false, 'total_amount' => 200, 'product_ids' => [$this->product->id],
        ]]);
    }

    public function test_forged_or_changed_callbacks_are_refused(): void
    {
        $transaction = $this->transaction($this->checkout()->json('data.payment.reference'));
        $hmac = app(PaymobClient::class)->sign($transaction);

        $this->paymobSends($transaction, 'wrong')->assertForbidden();
        $this->paymobSends($transaction, '')->assertForbidden();
        $this->paymobSends(['amount_cents' => 1] + $transaction, $hmac)->assertForbidden();
        $this->postJson('/api/payments/paymob/webhook', [])->assertForbidden();
        config(['services.paymob.hmac_secret' => null]);
        $this->paymobSends($transaction, hash_hmac('sha512', '', ''))->assertForbidden();

        $this->assertOrder('pending', 'awaiting', 8);
    }

    public function test_signature_matches_paymobs_field_order(): void
    {
        $transaction = $this->transaction('x', ['id' => 9]);
        $text = '20000' . '2026-12-28T22:49:19.086033' . 'EGP' . 'false' . 'false' . '9' . '11' . 'true' . 'false' . 'false' . 'false' . 'true' . 'false'
            . '77' . '5' . 'false' . '2346' . 'MasterCard' . 'card' . 'true';

        $this->assertSame(hash_hmac('sha512', $text, 'hmac'), app(PaymobClient::class)->sign($transaction));
    }

    public function test_wrong_amount_is_never_accepted_as_paid(): void
    {
        $this->paymobSends($this->transaction($this->checkout()->json('data.payment.reference'), ['amount_cents' => 100]))->assertOk();

        $this->assertOrder('cancelled', 'refund_needed', 10);
        $this->assertDatabaseHas('payments', ['status' => 'refund_needed', 'amount' => 100]);
        $this->assertSame(0, $this->purchasesSent());
    }

    public function test_declined_payment_can_be_tried_again_on_the_same_order(): void
    {
        $reference = $this->checkout()->json('data.payment.reference');
        $this->paymobSends($this->transaction($reference, ['success' => false]))->assertOk();
        $this->assertOrder('pending', 'awaiting', 8);
        $this->getJson("/api/payments/{$reference}")->assertJsonPath('data.declined', true);

        $second = $this->postJson("/api/payments/{$reference}/retry")->assertOk()->json('data.reference');
        $this->assertNotSame($reference, $second);
        $this->paymobSends($this->transaction($second))->assertOk();

        $this->assertOrder('pending', 'paid', 8);
        $this->postJson("/api/payments/{$reference}/retry")->assertStatus(409);
    }

    public function test_declined_then_paid_on_the_same_paymob_page(): void
    {
        // Paymob offers "Try again" itself, so both transactions carry the same reference
        $reference = $this->checkout()->json('data.payment.reference');
        $this->paymobSends($this->transaction($reference, ['success' => false]));
        $this->paymobSends($this->transaction($reference))->assertOk();

        $this->assertOrder('pending', 'paid', 8);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_second_payment_of_a_paid_order_is_flagged_for_refund(): void
    {
        $reference = $this->checkout()->json('data.payment.reference');
        $this->paymobSends($this->transaction($reference));
        $this->paymobSends($this->transaction($reference));

        $this->assertOrder('pending', 'paid', 8);
        $this->assertSame(['paid', 'refund_needed'], Payment::orderBy('id')->pluck('status')->all());
        $this->assertSame(1, $this->purchasesSent());

        // Marking the extra payment refunded leaves the order paid
        $this->actingAs($this->admin)->put(route('admin.payments.refunded', Payment::latest('id')->first()))->assertRedirect();
        $this->assertOrder('pending', 'paid', 8);
        $this->assertSame(['paid', 'refunded'], Payment::orderBy('id')->pluck('status')->all());
    }

    public function test_refund_callbacks_are_not_payments(): void
    {
        $reference = $this->checkout()->json('data.payment.reference');
        $this->paymobSends($this->transaction($reference));
        $this->paymobSends($this->transaction($reference, ['has_parent_transaction' => true, 'is_refund' => true]))->assertOk();

        $this->assertDatabaseCount('payments', 1);
        $this->assertOrder('pending', 'paid', 8);
    }

    // ── giving up ──────────────────────────────────────────────────────

    public function test_unpaid_order_expires_and_gives_back_stock_and_coupon_once(): void
    {
        $user = User::factory()->create();
        $coupon = Coupon::create(['code' => 'SAVE10', 'type' => 'percent', 'value' => 10]);
        $this->actingAs($user)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 2]);
        $reference = $this->checkout(['coupon_code' => 'SAVE10'], user: $user)->assertCreated()->json('data.payment.reference');
        $this->assertTrue($coupon->hasBeenUsedByUser($user->id));

        $this->travel(20)->minutes();
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('pending', 'awaiting', 8);

        $this->travel(11)->minutes();
        $this->artisan('orders:expire-unpaid');
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('cancelled', 'expired', 10);
        $this->assertSame(0, (int) $coupon->fresh()->times_used);
        $this->assertFalse($coupon->hasBeenUsedByUser($user->id));

        // Paid after all: taken back while the stock is there
        $this->paymobSends($this->transaction($reference, ['amount_cents' => 18000]))->assertOk();
        $this->assertOrder('pending', 'paid', 8);
        $this->assertSame(1, (int) $coupon->fresh()->times_used);
        $this->assertTrue($coupon->hasBeenUsedByUser($user->id));
    }

    public function test_paid_after_expiry_when_sold_out_needs_a_refund(): void
    {
        $reference = $this->checkout()->json('data.payment.reference');
        $this->travel(31)->minutes();
        $this->artisan('orders:expire-unpaid');
        $this->product->update(['stock' => 1]);

        $this->paymobSends($this->transaction($reference))->assertOk();
        $this->assertOrder('cancelled', 'refund_needed', 1);
        $this->assertStringContainsString('استرداد', $this->admin->notifications()->first()->data['message']);

        $this->actingAs($this->admin)->get(route('admin.orders.show', Order::first()))->assertOk()->assertSee('تم رد المبلغ للعميل');
        $this->actingAs($this->admin)->put(route('admin.payments.refunded', Payment::first()));
        $this->assertOrder('cancelled', 'refunded', 1);
    }

    public function test_missed_callback_is_found_by_asking_paymob(): void
    {
        config(['services.paymob.api_key' => 'key']);
        [$answer, $detail] = [500, null];
        Http::swap(new \Illuminate\Http\Client\Factory());
        $this->fakePaymob([
            'accept.paymob.com/api/auth/tokens' => Http::response(['token' => 'tok'], 201),
            'accept.paymob.com/api/ecommerce/orders/transaction_inquiry' => function ($request) use (&$answer, &$detail) {
                return $answer === 200 ? Http::response($this->transaction($request['merchant_order_id'])) : Http::response(['detail' => $detail], $answer);
            },
        ]);
        $this->checkout();
        $this->travel(31)->minutes();

        // Paymob cannot tell: don't cancel an order that may be paid
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('pending', 'awaiting', 8);

        // The API key is of another Paymob account: the same
        [$answer, $detail] = [404, 'Order Not Found'];
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('pending', 'awaiting', 8);

        $answer = 200;
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('pending', 'paid', 8);
        $this->assertSame(1, $this->purchasesSent());

        // Paymob says nobody paid: give up
        $this->checkout(key: 'attempt-2');
        $this->travel(31)->minutes();
        [$answer, $detail] = [404, 'Transaction Not Found'];
        $this->artisan('orders:expire-unpaid');
        $this->assertOrder('cancelled', 'expired', 8);
    }

    public function test_customer_cancels_an_unpaid_order_but_not_a_paid_one(): void
    {
        $user = User::factory()->create();
        $buy = function (string $key) use ($user) {
            $this->actingAs($user)->postJson('/api/cart', ['product_id' => $this->product->id, 'quantity' => 2]);

            return $this->checkout(key: $key, user: $user)->assertCreated();
        };

        $unpaid = $buy('one');
        $this->getJson('/api/orders')->assertJsonPath('data.0.payment_reference', $unpaid->json('data.payment.reference'));
        $this->postJson("/api/orders/{$unpaid->json('data.id')}/cancel")->assertOk();
        $this->assertOrder('cancelled', 'cancelled', 10);
        // Money that still arrives goes back, the customer no longer wants it
        $this->paymobSends($this->transaction($unpaid->json('data.payment.reference')));
        $this->assertOrder('cancelled', 'refund_needed', 10);

        $paid = $buy('two');
        $this->paymobSends($this->transaction($paid->json('data.payment.reference')));
        $this->postJson("/api/orders/{$paid->json('data.id')}/cancel")->assertStatus(422);
        $this->assertOrder('pending', 'paid', 8);
    }

    // ── dashboard ──────────────────────────────────────────────────────

    public function test_dashboard_leaves_out_unpaid_orders_and_protects_them(): void
    {
        $reference = $this->checkout()->json('data.payment.reference');
        $order = Order::first();
        $this->actingAs($this->admin);

        $this->assertSame(0, $this->get(route('admin.dashboard'))->assertOk()->viewData('stats')['total_orders']);
        $this->put(route('admin.orders.update', $order), ['status' => 'shipped'])->assertSessionHas('error');
        $this->patchJson("/api/orders/{$order->id}/status", ['status' => 'shipped'])->assertStatus(422);
        $this->assertOrder('pending', 'awaiting', 8);
        $this->get(route('admin.orders.index', ['payment' => 'awaiting']))->assertOk()->assertSee("#{$order->id}");
        $this->get(route('admin.orders.index', ['payment' => 'paid']))->assertOk()->assertDontSee("status-form-{$order->id}");

        $this->paymobSends($this->transaction($reference));
        $this->assertSame(1, $this->get(route('admin.dashboard'))->viewData('stats')['total_orders']);
        $this->put(route('admin.orders.update', $order), ['status' => 'processing'])->assertSessionHas('success');

        // Cancelling a paid order: stock back, money owed, and it stays cancelled
        $this->put(route('admin.orders.update', $order), ['status' => 'cancelled']);
        $this->assertOrder('cancelled', 'refund_needed', 10);
        $this->put(route('admin.orders.update', $order), ['status' => 'pending'])->assertSessionHas('error');
        $this->put(route('admin.payments.refunded', Payment::first()));
        $this->assertOrder('cancelled', 'refunded', 10);
    }
}
