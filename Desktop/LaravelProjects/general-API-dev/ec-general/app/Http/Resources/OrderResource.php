<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 注文。金額はすべて税込。tax_amount は内税額。
 * 注文確定日時は created_at（order_date カラムは持たない）。
 *
 * @mixin \App\Models\Order
 */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'order_number'   => $this->order_number,
            'status'         => $this->status,
            'payment_method' => $this->payment_method,
            'ordered_at'     => $this->created_at,

            'amount' => [
                'subtotal'     => $this->subtotal,
                'shipping_fee' => $this->shipping_fee,
                'total'        => $this->total_price,
                'tax_amount'   => $this->tax_amount,
            ],

            'shipping' => [
                'name'          => $this->shipping_name,
                'name_kana'     => $this->shipping_name_kana,
                'postal_code'   => $this->shipping_postal_code,
                'prefecture'    => $this->shipping_prefecture,
                'city'          => $this->shipping_city,
                'address_line1' => $this->shipping_address_line1,
                'address_line2' => $this->shipping_address_line2,
                'phone'         => $this->shipping_phone,
            ],

            'note'  => $this->note,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
