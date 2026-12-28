<?php

namespace App\View;

/** Arabic names of the payment statuses in the dashboard. */
class PaymentLabels
{
    public const ORDER = [
        'cod' => 'عند الاستلام',
        'awaiting' => 'في انتظار الدفع',
        'paid' => 'مدفوع',
        'expired' => 'انتهت مهلة الدفع',
        'cancelled' => 'أُلغي قبل الدفع',
        'refund_needed' => 'يحتاج استرداد',
        'refunded' => 'تم الاسترداد',
    ];

    public const PAYMENT = ['paid' => 'دفعة ناجحة', 'refund_needed' => 'دفعة تحتاج استرداد', 'refunded' => 'دفعة مستردة'];
}
