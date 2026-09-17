<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CreatureResource;
use App\Http\Resources\ProductResource;
use App\Http\Resources\SpeciesResource;
use App\Services\CatalogService;
use App\Services\SearchService;
use Illuminate\Http\Request;

/**
 * 全体ワード検索。種族・商品・個体の特徴を横断する。
 *
 * ?type を付けないと3種類それぞれの先頭12件と総件数を返す（検索結果トップ用）。
 * ?type=species|products|creatures を付けるとその種別だけをページングして返す。
 */
class SearchController extends ApiController
{
    public function __construct(
        private readonly SearchService $search,
        private readonly CatalogService $catalog,
    ) {
    }

    public function __invoke(Request $request)
    {
        $request->validate([
            'q'    => ['required', 'string', 'max:100'],
            'type' => ['nullable', 'in:all,species,products,creatures'],
        ], [], ['q' => '検索キーワード']);

        $keyword = (string) $request->query('q');
        $type    = (string) $request->query('type', 'all');
        $perPage = $this->perPage($request);

        return match ($type) {
            'species'   => $this->speciesOnly($keyword, $perPage),
            'products'  => $this->productsOnly($request, $keyword, $perPage),
            'creatures' => $this->creaturesOnly($keyword, $perPage),
            default     => $this->overview($keyword, $perPage),
        };
    }

    /** 3種別をまとめて返す。件数だけ先に見せて、続きは type 指定で取りに来てもらう */
    private function overview(string $keyword, int $perPage)
    {
        $species = $this->search->species($keyword)->with(['category', 'images'])
            ->orderByDesc('recommends')->orderBy('id')->limit($perPage)->get();

        $products = $this->search->products($keyword)->with(['species', 'images'])
            ->orderBy('name')->limit($perPage)->get();
        $this->catalog->attachStock($products);

        $creatures = $this->search->creatures($keyword)->with(['product', 'images'])
            ->orderByDesc('created_at')->limit($perPage)->get();

        return response()->json([
            'data' => [
                'species'   => SpeciesResource::collection($species),
                'products'  => ProductResource::collection($products),
                'creatures' => CreatureResource::collection($creatures),
            ],
            'meta' => [
                'keyword' => $keyword,
                'terms'   => $this->search->terms($keyword),
                'total'   => [
                    'species'   => $this->search->species($keyword)->count(),
                    'products'  => $this->search->products($keyword)->count(),
                    'creatures' => $this->search->creatures($keyword)->count(),
                ],
            ],
        ]);
    }

    private function speciesOnly(string $keyword, int $perPage)
    {
        $species = $this->search->species($keyword)
            ->with(['category', 'images'])
            ->orderByDesc('recommends')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return SpeciesResource::collection($species)
            ->additional(['meta' => ['keyword' => $keyword]]);
    }

    private function productsOnly(Request $request, string $keyword, int $perPage)
    {
        $query = $this->search->products($keyword)->with(['species', 'images', 'tags']);
        $this->catalog->applyProductSort($query, $this->sort($request, CatalogService::SORT_NAME));

        $products = $query->paginate($perPage)->withQueryString();
        $this->catalog->attachStock($products);

        return ProductResource::collection($products)
            ->additional(['meta' => ['keyword' => $keyword]]);
    }

    private function creaturesOnly(string $keyword, int $perPage)
    {
        $creatures = $this->search->creatures($keyword)
            ->with(['product.species', 'images'])
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();

        return CreatureResource::collection($creatures)
            ->additional(['meta' => ['keyword' => $keyword]]);
    }
}
