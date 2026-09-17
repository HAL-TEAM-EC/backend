<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;

/**
 * カテゴリ。parent_id による階層構造をそのまま返す。
 */
class CategoryController extends ApiController
{
    /**
     * カテゴリ一覧。
     * ?tree=1 で最上位から子をぶら下げた木構造、既定はフラットな一覧。
     * ?parent_id= で特定カテゴリの直下だけを取る。
     */
    public function index(Request $request)
    {
        if ($request->boolean('tree')) {
            $roots = Category::query()
                ->roots()
                ->with(['childrenRecursive', 'images'])
                ->withCount('species')
                ->orderBy('sort_order')
                ->get();

            return CategoryResource::collection($roots);
        }

        $query = Category::query()->with('images')->withCount('species');

        if ($request->has('parent_id')) {
            $parentId = $request->query('parent_id');

            if ($parentId === null || $parentId === '') {
                $query->roots();
            } else {
                $query->where('parent_id', (int) $parentId);
            }
        }

        return CategoryResource::collection(
            $query->orderBy('sort_order')->orderBy('id')->get()
        );
    }

    /** カテゴリ詳細。直下の子カテゴリを含む */
    public function show(Category $category)
    {
        $category->load(['images', 'children' => fn ($q) => $q->with('images')->withCount('species')])
            ->loadCount('species');

        return new CategoryResource($category);
    }
}
