<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CreatureResource;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CatalogService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * 商品一覧・詳細・在庫。
 *
 * 価格はすべて税込（base_price が税込のため）。
 * 在庫は (product_id, grade) の合算値で、StockService の定義に従う。
 */
class ProductController extends ApiController
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly StockService $stock,
    ) {
    }

    /**
     * 商品一覧。
     * ?species_id= / ?category_id= / ?tag= / ?in_stock=1 / ?sets=1 で絞り込む
     */
    public function index(Request $request)
    {
        $query = $this->catalog->productQuery()->with(['species', 'images', 'tags']);

        if ($request->filled('species_id')) {
            $query->where('species_id', $request->integer('species_id'));
        }

        if ($request->filled('category_id')) {
            $categoryId = $request->integer('category_id');
            $query->whereHas('species', fn (Builder $s) => $s->where('category_id', $categoryId));
        }

        if ($request->filled('tag')) {
            $tag = (string) $request->query('tag');
            $query->whereHas('tags', fn (Builder $t) => $t->where('slug', $tag)->orWhere('name', $tag));
        }

        // セット商品だけ / 単品だけ
        if ($request->has('sets')) {
            $request->boolean('sets') ? $query->sets() : $query->singles();
        }

        if ($request->boolean('in_stock')) {
            $this->catalog->onlyInStockProducts($query);
        }

        $this->catalog->applyProductSort($query, $this->sort($request, CatalogService::SORT_NAME));

        $products = $query->paginate($this->perPage($request))->withQueryString();
        $this->catalog->attachStock($products);

        return ProductResource::collection($products)->additional([
            'meta' => ['sort_options' => CatalogService::sortOptions()],
        ]);
    }

    /** 商品詳細。セット商品なら構成要素も返す */
    public function show(Product $product)
    {
        $product->load(['species.category', 'images', 'tags']);

        if ($product->isSet()) {
            $product->load('componentProducts.images');
            $this->catalog->attachStock($product->componentProducts);
        }

        $this->catalog->attachStock(collect([$product]));

        return new ProductResource($product);
    }

    /**
     * 商品の在庫。grade ごとの合算値を返す。
     *
     * 定義は「is_sellable = true かつ削除されていない個体の quantity 合計」。
     * 6 と 4 に分割されていても 10 として数える。
     */
    public function stock(Product $product)
    {
        $map = $this->stock->stockMap([$product->id]);

        $byGrade = [];
        foreach ($map as $key => $value) {
            [, $grade] = explode(':', (string) $key, 2);
            $byGrade[$grade] = $value;
        }

        $total = array_sum($byGrade);

        return response()->json([
            'data' => [
                'product_id' => $product->id,
                'by_grade'   => $byGrade,
                'total'      => $total,
                'moq_number' => $product->moq_number,
                // 最小注文数を満たせるか。合算値に対して判定する
                'orderable'  => $total >= $product->moq_number,
            ],
        ]);
    }

    /**
     * 商品に紐づく個体の一覧。
     *
     * 既定では名指しで選べる識別個体（quantity = 1）だけを返す。
     * ?all=1 を付けると個体群（quantity >= 2）も含める。
     * 履歴レコード・売却済み・死亡個体は販売可能フラグで除外される。
     */
    public function creatures(Request $request, Product $product)
    {
        $query = $product->creatures()
            ->sellable()
            ->inStock()
            ->with('images');

        if (! $request->boolean('all')) {
            // 名指し購入できるのは完全に識別された個体だけ
            $query->where('quantity', 1);
        }

        if ($request->filled('grade')) {
            $query->ofGrade((string) $request->query('grade'));
        }

        $creatures = $query->orderBy('created_at')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        // 単価の算出に商品が要る。1商品分なので関連付けるだけでよい
        $creatures->getCollection()->each->setRelation('product', $product);

        return CreatureResource::collection($creatures);
    }
}
