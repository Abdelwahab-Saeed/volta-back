<?php

namespace App\Http\Resources;

use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /** Where to pay an online order that was just placed (PaymentService::forClient). */
    public ?array $payment = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'full_name' => $this->full_name,
            'phone_number' => $this->phone_number,
            'phone_number_backup' => $this->phone_number_backup,
            'city' => $this->city,
            'state' => $this->state,
            'shipping_way' => $this->shipping_way,
            'address_line' => $this->address_line,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status ?? 'cod',
            'payment' => $this->when($this->payment !== null, $this->payment),
            // Lets the customer's order list continue an unpaid payment
            'payment_reference' => $this->whenLoaded('latestPayment', fn () => $this->latestPayment?->reference),
            'notes' => $this->notes,
            'subtotal' => (float) Money::toPounds($this->subtotal),
            'shipping_cost' => (float) Money::toPounds($this->shipping_cost),
            'discount_amount' => (float) Money::toPounds($this->discount_amount),
            'total_amount' => (float) Money::toPounds($this->total_amount),
            'coupon_code' => $this->coupon_code,
            'offer_id' => $this->offer_id,
            'offer_discount' => (float) Money::toPounds($this->offer_discount),
            // The offer as it was when bought (it may have been edited or deleted since)
            'offer' => $this->offer_snapshot ? [
                'id' => $this->offer_snapshot['id'],
                'name_ar' => $this->offer_snapshot['name_ar'],
                'name_en' => $this->offer_snapshot['name_en'],
                'type' => $this->offer_snapshot['type'],
                'sets' => $this->offer_snapshot['sets'],
            ] : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'user' => $this->whenLoaded('user'),
        ];
    }
}
