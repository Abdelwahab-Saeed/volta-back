<?php

namespace App\Models;

use App\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Model;

/**
 * One attempt to pay an order online. `reference` is what Paymob sends back to us, and what the result page
 * uses to ask for the status, so it must stay unguessable.
 */
class Payment extends Model
{
    public const PENDING = 'pending';
    public const FAILED = 'failed';
    public const PAID = 'paid';
    public const REFUND_NEEDED = 'refund_needed';
    public const REFUNDED = 'refunded';

    protected $fillable = ['order_id', 'reference', 'status', 'amount', 'intention_id', 'checkout_url', 'transaction_id',
        'source_type', 'client', 'expires_at', 'paid_at'];

    protected $hidden = ['checkout_url', 'client'];

    protected $casts = [
        'amount' => MoneyCast::class,
        'client' => 'array',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }
}
