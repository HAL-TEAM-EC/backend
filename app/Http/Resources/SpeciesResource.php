<?php

namespace App\Http\Resources;

use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 種族。ベタ、ヒキガエル、ヘラクレスオオカブトなどのレイヤー。
 *
 * recommends（おすすめ度）はユーザーに表示しない値なので出力に含めない。
 * 並び替えの内部指標としてのみ使う。
 *
 * @mixin \App\Models\Species
 */
class SpeciesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // CatalogService が付けた集計値。付いていないときは出さない
        $minPrice = $this->products_min_base_price;

        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'short_comment' => $this->short_comment,
            'description'   => $this->description,
            'long_comment'  => $this->long_comment,
            'category'      => new CategoryResource($this->whenLoaded('category')),
            'products'      => ProductResource::collection($this->whenLoaded('products')),
            'images'        => ImageResource::collection($this->whenLoaded('images')),

            $this->mergeWhen($minPrice !== null, fn () => [
                'price_from' => [
                    'tax_included' => (int) $minPrice,
                    'tax_excluded' => Tax::excluding((int) $minPrice),
                ],
            ]),

            $this->mergeWhen($this->latest_stock_at !== null, fn () => [
                'latest_stock_at' => $this->latest_stock_at,
            ]),
        ];
    }
}
