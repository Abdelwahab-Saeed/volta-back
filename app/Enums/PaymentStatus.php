<?php

namespace App\Enums;

/**
 * Where an order's money is (orders.payment_status). The parcel's progress is OrderStatus.
 */
enum PaymentStatus: string
{
    case COD = 'cod';
    case AWAITING = 'awaiting';           // chose online payment, stock held, not paid yet
    case PAID = 'paid';
    case EXPIRED = 'expired';             // not paid in time, so the order was cancelled
    case CANCELLED = 'cancelled';         // cancelled by someone before it was paid
    case REFUND_NEEDED = 'refund_needed'; // we hold money for an order that will not ship
    case REFUNDED = 'refunded';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Orders that never became real ones: not counted as sales, and nobody should prepare them. */
    public static function unconfirmed(): array
    {
        return [self::AWAITING->value, self::EXPIRED->value, self::CANCELLED->value];
    }
}
