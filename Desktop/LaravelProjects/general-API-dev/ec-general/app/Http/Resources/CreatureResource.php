<?php

namespace App\Http\Resources;

use App\Constants\CreatureGrade;
use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 個体。
 *
 * quantity = 1 は完全に識別された個体で、名指しで購入できる。
 * quantity >= 2 は識別不要な個体群で、「この群から何匹買う」という買い方になる。
 *
 * 管理用の情報（origin / is_sold / parent_id など）は店頭向けには返さない。
 *
 * @mixin \App\Models\Creature
 */
class CreatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $product   = $this->whenLoaded('product');
        $unitPrice = $this->relationLoaded('product') && $this->product !== null
            ? $this->product->base_price + $this->price_adjustment
            : null;

        return [
            'id'            => $this->id,
            'product_id'    => $this->product_id,
            'quantity'      => $this->quantity,
            'grade'         => $this->grade,
            'grade_label'   => CreatureGrade::labels()[$this->grade] ?? $this->grade,
            'gender'        => $this->gender,
            'status'        => $this->status,
            'comment'       => $this->comment,
            // 名指しで選べる個体かどうか
            'is_identified' => $this->quantity === 1,
            'images'        => ImageResource::collection($this->whenLoaded('images')),
            'product'       => new ProductResource($product),

            $this->mergeWhen($unitPrice !== null, fn () => [
                'price' => [
                    // price_adjustment は符号付き。値引きの場合は負値が入る
                    'tax_included'     => $unitPrice,
                    'tax_excluded'     => Tax::excluding($unitPrice),
                    'price_adjustment' => $this->price_adjustment,
                ],
            ]),
        ];
    }
}
