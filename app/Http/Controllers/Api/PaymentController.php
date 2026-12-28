<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\Paymob\PaymobClient;
use App\Support\Money;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Online payments. Guests pay too, so a payment is found by its unguessable reference, and the answers carry
 * no customer details.
 */
class PaymentController extends Controller
{
    use ApiResponse;

    public function __construct(private PaymentService $payments, private PaymobClient $paymob)
    {
    }

    /**
     * Called by Paymob after every payment attempt. The signature is the only proof it is Paymob.
     */
    public function webhook(Request $request)
    {
        // Saved-card callbacks have another type and signature; we don't save cards
        if ($request->input('type', 'TRANSACTION') !== 'TRANSACTION') {
            return response()->json(['received' => true]);
        }

        $transaction = $request->json('obj');
        if (!is_array($transaction) || !isset($transaction['id']) || !$this->paymob->validSignature($transaction, $request->query('hmac'))) {
            Log::warning('Paymob callback with a wrong signature', ['ip' => $request->ip()]);

            return response()->json(['received' => false], 403);
        }

        $this->payments->settle($transaction);

        return response()->json(['received' => true]);
    }

    /** Asked by the result page until the payment is settled. */
    public function show(string $reference)
    {
        $payment = Payment::where('reference', $reference)->firstOrFail();

        if ($payment->order->payment_status === PaymentStatus::AWAITING->value) {
            $this->payments->checkNowAndThen($payment);
        }

        return $this->successResponse($this->status($payment->fresh()));
    }

    /** Pay the same order again after a declined or abandoned attempt. */
    public function retry(string $reference)
    {
        $order = Payment::where('reference', $reference)->firstOrFail()->order;

        if ($order->payment_status !== PaymentStatus::AWAITING->value) {
            return $this->errorResponse(__('payments.closed'), 409);
        }
        if (!$this->paymob->enabled()) {
            return $this->errorResponse(__('payments.unavailable'), 503);
        }

        $payment = PaymentService::forClient($this->payments->start($order));

        return $payment['checkout_url'] ?? null
            ? $this->successResponse($payment)
            : $this->errorResponse(__('payments.unavailable'), 503);
    }

    private function status(Payment $payment): array
    {
        $order = $payment->order->load('items');

        return [
            'order_id' => $order->id,
            'payment_status' => $order->payment_status,
            // The last attempt was declined: the customer can try again
            'declined' => $order->payment_status === PaymentStatus::AWAITING->value
                && $order->latestPayment?->status === Payment::FAILED,
            'total_amount' => (float) Money::toPounds($order->total_amount),
            'product_ids' => $order->items->pluck('product_id')->unique()->values(),
        ];
    }
}
