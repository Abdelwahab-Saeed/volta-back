<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\PaymentAttentionNotification;
use App\Services\Paymob\PaymobClient;
use App\Services\Paymob\PaymobException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Online payment of an order: start an attempt, record what Paymob says about it, give up on unpaid orders.
 *
 * Only settle() marks an order paid, and it is only given transactions that came signed from Paymob or that we
 * asked Paymob for, never what the customer's browser says. The order row is locked first everywhere, so a
 * callback, the scheduled check and a cancellation can arrive together or twice.
 */
class PaymentService
{
    /** How long the customer has on Paymob's page, and how much longer the order waits for the answer. */
    public const LINK_MINUTES = 25;
    public const GRACE_MINUTES = 5;

    /** Every attempt holds the stock longer, so they are limited. */
    public const MAX_ATTEMPTS = 6;

    public function __construct(
        private PaymobClient $paymob,
        private OrderPlacer $orderPlacer,
        private OrderCanceller $orderCanceller,
    ) {
    }

    /**
     * An attempt the customer can pay with now. checkout_url is null when Paymob did not answer: the order is
     * kept, and the customer can try again from the result page.
     */
    public function start(Order $order): ?Payment
    {
        [$payment, $isNew] = DB::transaction(function () use ($order) {
            $locked = Order::lockForUpdate()->findOrFail($order->id);
            $latest = $locked->latestPayment()->first();

            if ($locked->payment_status !== PaymentStatus::AWAITING->value) {
                return [$latest, false];
            }

            // Still open: the same page, so the customer cannot pay two of them
            $stillOpen = $latest?->status === Payment::PENDING && $latest->expires_at->gt(now()->addMinutes(2));
            if ($latest && ($stillOpen || $locked->payments()->count() >= self::MAX_ATTEMPTS)) {
                return [$latest, false];
            }

            return [$locked->payments()->create([
                'reference' => (string) Str::uuid(),
                'status' => Payment::PENDING,
                'amount' => $locked->total_amount,
                'client' => MetaService::clientData(),
                'expires_at' => now()->addMinutes(self::LINK_MINUTES),
            ]), true];
        });

        if ($isNew) {
            // Outside the transaction: a slow answer must not keep the order locked
            try {
                $intention = $this->paymob->createIntention($payment, $order);
                $payment->update(['intention_id' => $intention['id'], 'checkout_url' => $intention['checkout_url']]);
            } catch (PaymobException $e) {
                Log::error('Paymob payment could not be started', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                $payment->update(['status' => Payment::FAILED]);
            }
        }

        return $payment;
    }

    /** What the storefront needs to send the customer to pay. */
    public static function forClient(?Payment $payment): ?array
    {
        return $payment ? [
            'reference' => $payment->reference,
            'checkout_url' => $payment->status === Payment::PENDING ? $payment->checkout_url : null,
        ] : null;
    }

    /**
     * Record a Paymob transaction. Safe to call again with the same one.
     */
    public function settle(array $transaction): void
    {
        $reference = data_get($transaction, 'order.merchant_order_id');
        $payment = is_string($reference) ? Payment::where('reference', $reference)->first() : null;
        if (!$payment) {
            Log::warning('Paymob transaction for an unknown payment', ['transaction_id' => $transaction['id'] ?? null]);

            return;
        }

        // Refunds and voids are transactions as well. They are made in Paymob's dashboard and marked in ours.
        $notAPayment = ($transaction['has_parent_transaction'] ?? false) || ($transaction['is_refund'] ?? false) || ($transaction['is_void'] ?? false)
            || ($transaction['is_refunded'] ?? false) || ($transaction['is_voided'] ?? false);
        if ($notAPayment || ($transaction['pending'] ?? false)) {
            return;
        }

        $result = DB::transaction(fn () => $this->record($payment->id, $payment->order_id, $transaction));

        if ($result === null) {
            return;
        }
        [$order, $paid, $problem] = $result;

        if ($problem) {
            Log::error('Paymob payment needs a refund', ['order_id' => $order->id, 'transaction_id' => $transaction['id'], 'reason' => $problem]);
            Notification::send(User::where('role', 'admin')->get(), new PaymentAttentionNotification($order, $problem));

            return;
        }

        $client = $paid->client ?? [];
        $paid->update(['client' => null]);
        $this->orderPlacer->announce($order, $client);
    }

    /**
     * @return array{0: Order, 1: Payment, 2: ?string}|null  the order, its successful payment and why it must be
     *                                                      refunded (null: all good). Null when nothing is new.
     */
    private function record(int $paymentId, int $orderId, array $transaction): ?array
    {
        $order = Order::withTrashed()->lockForUpdate()->findOrFail($orderId);
        $payment = Payment::findOrFail($paymentId);
        $transactionId = (string) $transaction['id'];

        if (Payment::where('transaction_id', $transactionId)->exists()) {
            return null;
        }

        if (!($transaction['success'] ?? false)) {
            // Declined: the order keeps waiting, the customer may try again
            if ($payment->status === Payment::PENDING) {
                $payment->update(['status' => Payment::FAILED]);
            }

            return null;
        }

        // A second successful transaction on an attempt that already has one gets its own row to refund
        if ($payment->transaction_id) {
            $payment = $order->payments()->create(['reference' => (string) Str::uuid(), 'amount' => (int) $transaction['amount_cents']]);
        }

        $problem = $this->accept($order, $payment, $transaction);

        $payment->update([
            'status' => $problem ? Payment::REFUND_NEEDED : Payment::PAID,
            'amount' => (int) $transaction['amount_cents'],
            'transaction_id' => $transactionId,
            'source_type' => data_get($transaction, 'source_data.type'),
            'paid_at' => now(),
        ]);

        return [$order, $payment, $problem];
    }

    /**
     * Mark the order paid, or say why its money has to go back.
     */
    private function accept(Order $order, Payment $payment, array $transaction): ?string
    {
        $status = PaymentStatus::from($order->payment_status);

        if (in_array($status, [PaymentStatus::PAID, PaymentStatus::REFUND_NEEDED, PaymentStatus::REFUNDED], true)) {
            return 'تم دفع الطلب أكثر من مرة';
        }

        $expected = (int) $transaction['amount_cents'] === (int) $order->total_amount
            && ($transaction['currency'] ?? null) === 'EGP'
            && in_array((int) ($transaction['integration_id'] ?? 0), $this->paymob->integrationIds(), true);

        $problem = match (true) {
            !$expected => 'المبلغ المدفوع لا يطابق الطلب',
            $order->trashed(), $status === PaymentStatus::CANCELLED => 'تم الدفع بعد إلغاء الطلب',
            $status === PaymentStatus::EXPIRED && !$this->revive($order) => 'تم الدفع بعد انتهاء المهلة والمنتج لم يعد متوفراً',
            default => null,
        };

        if ($problem && $status === PaymentStatus::AWAITING) {
            $this->orderCanceller->cancelUnpaid($order, PaymentStatus::CANCELLED);
        }
        $order->update(['payment_status' => $problem ? PaymentStatus::REFUND_NEEDED->value : PaymentStatus::PAID->value]);

        return $problem;
    }

    /**
     * Paid just after we gave up on the order: take the stock (and the coupon) again if it is still there.
     */
    private function revive(Order $order): bool
    {
        try {
            $this->orderPlacer->reserveAgain($order);
        } catch (InsufficientStockException) {
            return false;
        }

        if ($order->coupon_code && $coupon = Coupon::where('code', $order->coupon_code)->first()) {
            $coupon->increment('times_used');
            if ($order->user_id) {
                $coupon->users()->attach($order->user_id, ['order_id' => $order->id]);
            }
        }
        $order->update(['status' => OrderStatus::PENDING->value]);

        return true;
    }

    /**
     * Ask Paymob about a payment whose callback has not arrived.
     *
     * @return bool  false when Paymob could not tell, so the order must not be given up on yet
     */
    public function check(Payment $payment): bool
    {
        if (!$this->paymob->canInquire()) {
            return true;
        }

        try {
            if ($transaction = $this->paymob->findTransaction($payment)) {
                // The answer is about the reference we asked for
                data_set($transaction, 'order.merchant_order_id', $payment->reference);
                $this->settle($transaction);
            }

            return true;
        } catch (PaymobException $e) {
            Log::warning('Paymob payment could not be checked', ['payment_id' => $payment->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** For the result page, which asks every few seconds: the callback normally comes first. */
    public function checkNowAndThen(Payment $payment): void
    {
        if ($this->paymob->canInquire() && $payment->created_at->lt(now()->subSeconds(20)) && Cache::add("payment-check-{$payment->id}", 1, 15)) {
            $this->check($payment);
        }
    }

    /**
     * Cancel orders nobody paid in time, after asking Paymob one last time.
     *
     * @return int  how many were given up on
     */
    public function expireUnpaid(): int
    {
        $expired = 0;

        Order::where('payment_status', PaymentStatus::AWAITING->value)
            ->where('created_at', '<', now()->subMinutes(self::LINK_MINUTES + self::GRACE_MINUTES))
            ->whereDoesntHave('payments', fn ($query) => $query->where('expires_at', '>', now()->subMinutes(self::GRACE_MINUTES)))
            ->with('payments')
            ->chunkById(50, function ($orders) use (&$expired) {
                foreach ($orders as $order) {
                    $answered = $order->payments->every(fn (Payment $payment) => $this->check($payment));

                    // Paymob down: wait for it, but not forever
                    if (!$answered && $order->created_at->gt(now()->subHours(6))) {
                        continue;
                    }

                    $expired += (int) DB::transaction(function () use ($order) {
                        $locked = Order::lockForUpdate()->findOrFail($order->id);

                        return $this->orderCanceller->cancelUnpaid($locked, PaymentStatus::EXPIRED);
                    });
                }
            });

        return $expired;
    }

    /**
     * An admin gave the money back in Paymob's dashboard.
     */
    public function markRefunded(Payment $payment): bool
    {
        return DB::transaction(function () use ($payment) {
            $order = Order::withTrashed()->lockForUpdate()->findOrFail($payment->order_id);
            $payment->refresh();
            if ($payment->status !== Payment::REFUND_NEEDED) {
                return false;
            }

            $payment->update(['status' => Payment::REFUNDED]);
            // A double payment of an order that ships leaves the order itself paid
            if ($order->payment_status === PaymentStatus::REFUND_NEEDED->value && !$order->payments()->where('status', Payment::REFUND_NEEDED)->exists()) {
                $order->update(['payment_status' => PaymentStatus::REFUNDED->value]);
            }

            return true;
        });
    }
}
