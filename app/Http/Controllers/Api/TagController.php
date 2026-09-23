<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\TagResource;
use App\Models\Tag;

/** タグ。商品の絞り込みに使う */
class TagController extends ApiController
{
    public function index()
    {
        return TagResource::collection(
            Tag::query()->withCount('products')->orderBy('name')->get()
        );
    }

    public function show(Tag $tag)
    {
        return new TagResource($tag);
    }
}
