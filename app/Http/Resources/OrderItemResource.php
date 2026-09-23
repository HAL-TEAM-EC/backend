<?php

namespace App\Http\Resources;

use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 注文明細。
 *
 * 表示に使うのは product_name と attributes のスナップショットが正。
 * 商品が改名されたり論理削除されても、注文時点の内容が残るようにしてある。
 * リレーションは管理者が元商品を辿るためのもので、表示用に引き直さないこと。
 *
 * @mixin \App\Models\OrderItem
 */
class OrderItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            // 購入時点のスナップショット
            'product_name' => $this->product_name,
            'attributes'   => $this->snapshot(),
            'quantity'     => $this->quantity,
            'price'        => [
                'unit_tax_included' => $this->purchase_unit_price,
                'subtotal'          => $this->purchase_subtotal,
                'subtotal_tax'      => Tax::includedIn($this->purchase_subtotal),
            ],
            // 元データへの参照。表示用ではない
            'product_id'  => $this->product_id,
            'creature_id' => $this->creature_id,
        ];
    }
}
