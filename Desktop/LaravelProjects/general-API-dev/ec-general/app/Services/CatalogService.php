<?php

namespace App\Services;

use App\Models\Creature;
use App\Models\Product;
use App\Models\Species;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * 店頭向けの一覧・並び替え。
 *
 * 並び替えの指標はテーブルをまたぐ。
 *   おすすめ順 … species.recommends（ユーザーには表示しない内部指標）
 *   新着順     … creatures の最新入荷日時。商品や種族そのものの作成日ではない
 *   価格順     … products.base_price（税込）。種族一覧では所属商品の最安値
 * いずれも集計値なのでアクセサでは表現できず、N+1 になるため
 * すべてサブクエリで一括取得する。
 */
class CatalogService
{
    /** 一覧のページあたり件数 */
    public const PER_PAGE = 12;

    public const SORT_RECOMMENDED = 'recommended';
    public const SORT_NEWEST      = 'newest';
    public const SORT_PRICE_ASC   = 'price_asc';
    public const SORT_PRICE_DESC  = 'price_desc';
    public const SORT_NAME        = 'name';

    public function __construct(private readonly StockService $stock)
    {
    }

    /** @return list<string> 受け付ける並び順 */
    public static function sortOptions(): array
    {
        return [
            self::SORT_RECOMMENDED,
            self::SORT_NEWEST,
            self::SORT_PRICE_ASC,
            self::SORT_PRICE_DESC,
            self::SORT_NAME,
        ];
    }

    // ------------------------------------------------------------------
    // 種族
    // ------------------------------------------------------------------

    /**
     * 並び替えに必要な集計値を載せた種族クエリ。
     *
     * products_min_base_price … 所属商品の最安値（税込）
     * latest_stock_at         … 販売可能な個体が最後に入荷した日時
     */
    public function speciesQuery(): Builder
    {
        return Species::query()
            ->addSelect(['products_min_base_price' => Product::query()
                ->selectRaw('min(base_price)')
                ->whereColumn('products.species_id', 'species.id'),
            ])
            ->addSelect(['latest_stock_at' => Creature::query()
                ->selectRaw('max(creatures.created_at)')
                ->join('products as stock_products', 'stock_products.id', '=', 'creatures.product_id')
                ->whereColumn('stock_products.species_id', 'species.id')
                ->whereNull('stock_products.deleted_at')
                ->where('creatures.is_sellable', true),
            ]);
    }

    public function applySpeciesSort(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            // recommends は NULL 可。DESC なら MySQL / SQLite とも NULL が後ろに来る
            self::SORT_RECOMMENDED => $query->orderByDesc('recommends')->orderBy('id'),
            self::SORT_NEWEST      => $query->orderByRaw('latest_stock_at is null asc')
                                            ->orderByDesc('latest_stock_at')->orderBy('id'),
            self::SORT_PRICE_ASC   => $query->orderByRaw('products_min_base_price is null asc')
                                            ->orderBy('products_min_base_price')->orderBy('id'),
            self::SORT_PRICE_DESC  => $query->orderByRaw('products_min_base_price is null asc')
                                            ->orderByDesc('products_min_base_price')->orderBy('id'),
            default                => $query->orderBy('name')->orderBy('id'),
        };
    }

    /** 販売可能な在庫を持つ種族だけに絞る */
    public function onlyInStockSpecies(Builder $query): Builder
    {
        return $query->whereHas('products', fn (Builder $products) => $products
            ->whereHas('creatures', fn (Builder $creatures) => $creatures
                ->where('is_sellable', true)
                ->where('quantity', '>', 0)));
    }

    // ------------------------------------------------------------------
    // 商品
    // ------------------------------------------------------------------

    public function productQuery(): Builder
    {
        return Product::query()
            ->addSelect(['latest_stock_at' => Creature::query()
                ->selectRaw('max(creatures.created_at)')
                ->whereColumn('creatures.product_id', 'products.id')
                ->where('creatures.is_sellable', true),
            ]);
    }

    public function applyProductSort(Builder $query, string $sort): Builder
    {
        return match ($sort) {
            // 商品自身は recommends を持たないので、種族のおすすめ度を使う
            self::SORT_RECOMMENDED => $query
                ->orderByDesc(Species::query()->selectRaw('recommends')->whereColumn('species.id', 'products.species_id'))
                ->orderBy('growth_stage_order')->orderBy('id'),
            self::SORT_NEWEST      => $query->orderByRaw('latest_stock_at is null asc')
                                            ->orderByDesc('latest_stock_at')->orderBy('id'),
            self::SORT_PRICE_ASC   => $query->orderBy('base_price')->orderBy('id'),
            self::SORT_PRICE_DESC  => $query->orderByDesc('base_price')->orderBy('id'),
            default                => $query->orderBy('growth_stage_order')->orderBy('name')->orderBy('id'),
        };
    }

    /** 販売可能な在庫を持つ商品だけに絞る */
    public function onlyInStockProducts(Builder $query): Builder
    {
        return $query->whereHas('creatures', fn (Builder $creatures) => $creatures
            ->where('is_sellable', true)
            ->where('quantity', '>', 0));
    }

    // ------------------------------------------------------------------
    // 在庫の付与
    // ------------------------------------------------------------------

    /**
     * 商品コレクションに grade 別在庫を載せる。
     *
     * 在庫は (product_id, grade) の GROUP BY なので、1商品1値では表現できない。
     * 一覧で1件ずつ数えると N+1 になるため、必ずこのメソッドで一括取得すること。
     *
     * 値はモデルの属性として載せるが、products テーブルには存在しない列なので
     * このインスタンスをそのまま save() しないこと（表示専用）。
     *
     * @param  Collection<int, Product>|LengthAwarePaginator  $products
     */
    public function attachStock(Collection|LengthAwarePaginator $products): void
    {
        $items = $products instanceof LengthAwarePaginator
            ? collect($products->items())
            : $products;

        if ($items->isEmpty()) {
            return;
        }

        $map = $this->stock->stockMap($items->pluck('id')->unique()->all());

        // "productId:grade" => 在庫 を productId 単位にまとめ直す
        $byProduct = [];
        foreach ($map as $key => $value) {
            [$productId, $grade] = explode(':', (string) $key, 2);
            $byProduct[(int) $productId][$grade] = $value;
        }

        foreach ($items as $product) {
            $product->setAttribute('stock_by_grade', $byProduct[$product->id] ?? []);
        }
    }
}
