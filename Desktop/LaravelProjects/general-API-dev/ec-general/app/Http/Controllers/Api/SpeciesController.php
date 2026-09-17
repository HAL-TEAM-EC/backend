<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ProductResource;
use App\Http\Resources\SpeciesResource;
use App\Models\Category;
use App\Models\Species;
use App\Services\CatalogService;
use Illuminate\Http\Request;

/**
 * 種族一覧・詳細。カテゴリ別の絞り込みと並び替えを担う。
 *
 * 並び順:
 *   recommended … おすすめ度（species.recommends）。既定
 *   newest      … 販売可能な個体の最新入荷日時（creatures 由来）
 *   price_asc / price_desc … 所属商品の最安値（税込）
 *   name        … 名前順
 */
class SpeciesController extends ApiController
{
    public function __construct(private readonly CatalogService $catalog)
    {
    }

    /**
     * 種族一覧。
     * ?category_id= でカテゴリ配下に絞る（下位カテゴリも含む）
     * ?in_stock=1   で在庫のあるものだけ
     */
    public function index(Request $request)
    {
        $query = $this->catalog->speciesQuery()->with(['category', 'images']);

        if ($request->filled('category_id')) {
            $category = Category::find($request->integer('category_id'));

            if ($category !== null) {
                $query->whereIn('category_id', $this->categoryIdsWithDescendants($category));
            }
        }

        if ($request->boolean('in_stock')) {
            $this->catalog->onlyInStockSpecies($query);
        }

        $this->catalog->applySpeciesSort($query, $this->sort($request));

        $species = $query->paginate($this->perPage($request))->withQueryString();

        return SpeciesResource::collection($species)->additional([
            'meta' => [
                'sort'          => $this->sort($request),
                'sort_options'  => CatalogService::sortOptions(),
            ],
        ]);
    }

    /** 種族詳細。成長段階ごとの商品と在庫を併せて返す */
    public function show(Species $species)
    {
        $species->load(['category', 'images', 'products.images', 'products.tags']);

        $this->catalog->attachStock($species->products);

        return (new SpeciesResource($species))->additional([
            'meta' => ['product_count' => $species->products->count()],
        ]);
    }

    /** ある種族の商品（成長段階）一覧 */
    public function products(Request $request, Species $species)
    {
        $query = $this->catalog->productQuery()
            ->where('species_id', $species->id)
            ->with(['images', 'tags']);

        if ($request->boolean('in_stock')) {
            $this->catalog->onlyInStockProducts($query);
        }

        $this->catalog->applyProductSort($query, $this->sort($request, CatalogService::SORT_NAME));

        $products = $query->paginate($this->perPage($request))->withQueryString();
        $this->catalog->attachStock($products);

        return ProductResource::collection($products);
    }

    /**
     * カテゴリとその子孫のIDを集める。
     * カテゴリは3階層程度なので、素直に降りていく。
     *
     * @return list<int>
     */
    private function categoryIdsWithDescendants(Category $category): array
    {
        $ids     = [$category->id];
        $current = [$category->id];

        // 階層が深くなっても暴走しないよう上限を設ける
        for ($depth = 0; $depth < 10 && $current !== []; $depth++) {
            $current = Category::query()
                ->whereIn('parent_id', $current)
                ->pluck('id')
                ->all();

            $ids = array_merge($ids, $current);
        }

        return array_values(array_unique($ids));
    }
}
