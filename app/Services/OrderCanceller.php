<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * The only place an order's status changes after it was placed, so cancelling always puts its stock back,
 * and only once: the order row is locked, and a second cancel (double click, customer and admin at the same
 * moment) finds it already cancelled.
 */
class OrderCanceller
{
    /**
     * @param  bool  $byCustomer  Customers can only cancel, while the order is pending and we hold no money for it
     * @return bool  false when this order cannot get that status (nothing changed)
     */
    public function changeStatus(Order $order, string $status, bool $byCustomer = false): bool
    {
        $changed = DB::transaction(function () use ($order, $status, $byCustomer) {
            // Read again under the lock: $order may be older than another request's change
            $locked = Order::withTrashed()->lockForUpdate()->findOrFail($order->id);

            if ($byCustomer && ($locked->status !== OrderStatus::PENDING->value || $locked->payment_status === PaymentStatus::PAID->value)) {
                return false;
            }
            if ($locked->status === $status) {
                return true;
            }
            if (!in_array($status, $locked->allowedStatuses(), true)) {
                return false;
            }
            if ($locked->payment_status === PaymentStatus::AWAITING->value) {
                return $this->cancelUnpaid($locked, PaymentStatus::CANCELLED);
            }

            $locked->update(['status' => $status]);

            if ($status === OrderStatus::CANCELLED->value) {
                $this->restoreStock($locked);

                if ($locked->payment_status === PaymentStatus::PAID->value) {
                    $locked->update(['payment_status' => PaymentStatus::REFUND_NEEDED->value]);
                    $locked->payments()->where('status', Payment::PAID)->update(['status' => Payment::REFUND_NEEDED]);
                }
            }

            return true;
        });

        $order->refresh();

        return $changed;
    }

    /**
     * Cancel an online order that was never paid, as if it had not been placed: the coupon can be used again too.
     * Call it with the order row locked.
     */
    public function cancelUnpaid(Order $locked, PaymentStatus $reason): bool
    {
        if ($locked->payment_status !== PaymentStatus::AWAITING->value) {
            return false;
        }

        $locked->update(['status' => OrderStatus::CANCELLED->value, 'payment_status' => $reason->value]);
        $this->restoreStock($locked);

        if ($locked->coupon_code && $coupon = Coupon::withTrashed()->where('code', $locked->coupon_code)->latest('id')->first()) {
            Coupon::withTrashed()->whereKey($coupon->id)->where('times_used', '>', 0)->decrement('times_used');
            $coupon->users()->wherePivot('order_id', $locked->id)->detach();
        }

        return true;
    }

    /**
     * Gifts are order lines too, so their units come back as well. Deleted products keep a correct stock.
     */
    private function restoreStock(Order $order): void
    {
        // Ordered by product, so two cancellations lock the products in the same order
        foreach ($order->items()->orderBy('product_id')->get() as $item) {
            Product::withTrashed()->whereKey($item->product_id)->increment('stock', $item->quantity);
        }
    }
}
