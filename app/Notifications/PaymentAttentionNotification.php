<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Money arrived that has to be given back in Paymob's dashboard. */
class PaymentAttentionNotification extends Notification
{
    use Queueable;

    public function __construct(public Order $order, public string $reason)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'message' => "دفعة تحتاج إلى استرداد للطلب رقم #{$this->order->id}: {$this->reason}",
        ];
    }
}
