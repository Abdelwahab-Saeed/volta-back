<?php

namespace App\Services\Paymob;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Everything that talks Paymob: creating a payment page, checking a callback's signature, looking a payment up.
 * Test or live mode is decided by the keys; the address is the same.
 */
class PaymobClient
{
    private const API = 'https://accept.paymob.com';
    private const CHECKOUT = 'https://eg.checkout.paymob.com/';

    /** The signed fields of a transaction callback, in Paymob's order. */
    private const SIGNED_FIELDS = [
        'amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id', 'integration_id',
        'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment', 'is_voided', 'order.id',
        'owner', 'pending', 'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
    ];

    /** New online payments can be started. Callbacks are handled even when this is off (payments under way). */
    public function enabled(): bool
    {
        return config('services.paymob.enabled')
            && config('services.paymob.secret_key')
            && config('services.paymob.public_key')
            && config('services.paymob.hmac_secret')
            && $this->integrationIds() !== [];
    }

    /** @return int[] */
    public function integrationIds(): array
    {
        return array_values(array_filter(array_map('intval', [
            config('services.paymob.card_integration_id'),
            config('services.paymob.wallet_integration_id'),
        ])));
    }

    /**
     * @return array{id: string, checkout_url: string}
     *
     * @throws PaymobException
     */
    public function createIntention(Payment $payment, Order $order): array
    {
        [$firstName, $lastName] = $this->splitName($order->full_name);

        $response = $this->send(fn () => Http::withHeaders(['Authorization' => 'Token ' . config('services.paymob.secret_key')])
            ->acceptJson()->timeout(15)->connectTimeout(5)
            ->post(self::API . '/v1/intention/', [
                'amount' => $payment->amount, // Paymob counts in piasters too
                'currency' => 'EGP',
                'payment_methods' => $this->integrationIds(),
                // One line for the whole order: Paymob wants the lines to add up to the amount, and shipping,
                // coupons and offers would not.
                'items' => [['name' => "Order #{$order->id}", 'amount' => $payment->amount, 'quantity' => 1]],
                'billing_data' => ['first_name' => $firstName, 'last_name' => $lastName, 'phone_number' => $order->phone_number],
                'special_reference' => $payment->reference,
                'expiration' => max(60, (int) now()->diffInSeconds($payment->expires_at)),
                'notification_url' => config('services.paymob.webhook_url') ?: rtrim(config('app.url'), '/') . '/api/payments/paymob/webhook',
                'redirection_url' => rtrim(config('app.frontend_url'), '/') . '/payment/result?ref=' . $payment->reference,
            ]));

        $secret = $response->json('client_secret');
        if (!$response->successful() || !$secret) {
            throw new PaymobException("Paymob refused the payment ({$response->status()}): " . mb_substr($response->body(), 0, 500));
        }

        // Paymob silently drops an integration id it does not know when another one is valid
        $missing = array_diff($this->integrationIds(), array_column($response->json('payment_methods') ?? [], 'integration_id'));
        if ($missing) {
            Log::warning('Paymob does not offer some configured payment methods', ['integration_ids' => array_values($missing)]);
        }

        return [
            'id' => (string) $response->json('id'),
            'checkout_url' => self::CHECKOUT . '?' . http_build_query([
                'publicKey' => config('services.paymob.public_key'),
                'clientSecret' => $secret,
            ]),
        ];
    }

    public function validSignature(array $transaction, ?string $signature): bool
    {
        $secret = config('services.paymob.hmac_secret');
        if (!$secret || !$signature) {
            return false;
        }

        return hash_equals($this->sign($transaction), strtolower($signature));
    }

    public function sign(array $transaction): string
    {
        $text = implode('', array_map(function (string $field) use ($transaction) {
            $value = data_get($transaction, $field);

            return is_bool($value) ? ($value ? 'true' : 'false') : (is_scalar($value) ? (string) $value : '');
        }, self::SIGNED_FIELDS));

        return hash_hmac('sha512', $text, (string) config('services.paymob.hmac_secret'));
    }

    /** Looking payments up needs the account's API key as well. */
    public function canInquire(): bool
    {
        return (bool) config('services.paymob.api_key');
    }

    /**
     * The last transaction of a payment, straight from Paymob; null when the customer never tried to pay.
     *
     * @throws PaymobException when Paymob could not answer
     */
    public function findTransaction(Payment $payment): ?array
    {
        if (!$payment->intention_id) {
            return null; // Paymob never made a page for it
        }

        $response = $this->send(fn () => Http::acceptJson()->timeout(10)->connectTimeout(5)
            ->post(self::API . '/api/ecommerce/orders/transaction_inquiry', [
                'auth_token' => $this->authToken(),
                'merchant_order_id' => $payment->reference,
            ]));

        // "Order Not Found" is also a 404, but means the API key belongs to another Paymob account than the one
        // that made the page: that must not pass for "not paid"
        if ($response->status() === 404 && $response->json('detail') === 'Transaction Not Found') {
            return null;
        }
        if (!$response->successful() || !$response->json('id')) {
            if ($response->status() === 401) {
                Cache::forget('paymob-auth-token');
            }
            throw new PaymobException("Paymob inquiry failed ({$response->status()}): " . mb_substr((string) $response->json('detail'), 0, 200));
        }

        return $response->json();
    }

    private function authToken(): string
    {
        return Cache::remember('paymob-auth-token', now()->addMinutes(45), function () { // valid for an hour
            $token = $this->send(fn () => Http::acceptJson()->timeout(10)->connectTimeout(5)
                ->post(self::API . '/api/auth/tokens', ['api_key' => config('services.paymob.api_key')]))->json('token');

            return $token ?: throw new PaymobException('Paymob did not accept the API key');
        });
    }

    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $e) {
            throw new PaymobException('Paymob could not be reached', previous: $e);
        }
    }

    /** Paymob requires a last name; the checkout asks for one full name. */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2);

        return [mb_substr($parts[0], 0, 50), mb_substr($parts[1] ?? $parts[0], 0, 50)];
    }
}
