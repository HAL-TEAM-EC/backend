<?php

namespace App\Http\Resources;

use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 商品。価格はすべて税込を正として返す。
 *
 * 在庫は grade 単位の集計なのでモデルのアクセサにはしていない。
 * コントローラが StockService::stockMap() で一括取得し、
 * CatalogService::attachStock() でモデルに載せたものをここで読む。
 *
 * @mixin \App\Models\Product
 */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var array<string, int>|null $stock grade => 在庫数 */
        $stock = $this->stock_by_grade;

        return [
            'id'                 => $this->id,
            'name'               => $this->name,
            'description'        => $this->description,
            'growth_stage_name'  => $this->growth_stage_name,
            'growth_stage_order' => $this->growth_stage_order,
            'is_set'             => $this->species_id === null,
            'moq_number'         => $this->moq_number,

            // base_price は税込。税抜と内税額は表示用に計算して返す
            'price' => [
                'tax_included' => $this->base_price,
                'tax_excluded' => Tax::excluding($this->base_price),
                'tax_amount'   => Tax::includedIn($this->base_price),
                'tax_rate'     => Tax::RATE_PERCENT,
            ],

            'species'    => new SpeciesResource($this->whenLoaded('species')),
            'tags'       => TagResource::collection($this->whenLoaded('tags')),
            'images'     => ImageResource::collection($this->whenLoaded('images')),

            // セット商品の構成要素
            'components' => ProductResource::collection($this->whenLoaded('componentProducts')),

            // 在庫。読み込んでいないときはキー自体を出さない
            $this->mergeWhen($stock !== null, fn () => [
                'stock' => [
                    'by_grade'  => $stock,
                    'total'     => array_sum($stock ?? []),
                    'in_stock'  => array_sum($stock ?? []) > 0,
                    // 最小注文数を満たせるだけの在庫があるか
                    'orderable' => array_sum($stock ?? []) >= $this->moq_number,
                ],
            ]),
        ];
    }
}
