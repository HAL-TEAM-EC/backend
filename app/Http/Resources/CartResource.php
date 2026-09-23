<?php

namespace App\Http\Resources;

use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * カート1行。
 *
 * creature が null なのは異常ではなく通常系。quantity >= 2 の個体群から
 * 数量だけ指定した場合で、どの個体を引き当てるかは注文確定時に決まる。
 *
 * ER図の注記どおり「他の画面に遷移するタイミングで creature の状態が
 * 変わっていないか確認し、変わっていたら注意表示と価格の変更」を行うため、
 * 行ごとの警告を alerts として返す。CartService::review() が組み立てる。
 *
 * @mixin \App\Models\Cart
 */
class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $unitPrice = $this->unit_price;
        $subtotal  = $unitPrice === null ? null : $unitPrice * $this->quantity;

        return [
            'id'            => $this->id,
            'product_id'    => $this->product_id,
            'grade'         => $this->grade,
            'creature_id'   => $this->creature_id,
            // creature_id が入っていれば識別個体を名指しした行
            'is_identified' => $this->creature_id !== null,
            'quantity'      => $this->quantity,
            'product'       => new ProductResource($this->whenLoaded('product')),
            'creature'      => new CreatureResource($this->whenLoaded('creature')),

            $this->mergeWhen($unitPrice !== null, fn () => [
                'price' => [
                    'unit_tax_included' => $unitPrice,
                    'subtotal'          => $subtotal,
                    'subtotal_tax'      => Tax::includedIn((int) $subtotal),
                ],
            ]),

            // 在庫やMOQの状況。注文可否の事前表示に使う
            'availability' => [
                'stock'       => $this->available_stock,
                'orderable'   => $this->is_orderable,
                'moq_number'  => $this->moq_number,
            ],

            // 'creature_sold' / 'out_of_stock' / 'below_moq' / 'price_changed' など
            'alerts' => $this->alerts ?? [],
        ];
    }
}
