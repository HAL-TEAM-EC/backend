<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Category */
class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // 直下だけ読んだ場合と、木構造として再帰的に読んだ場合の
        // どちらでも children として返す
        $children = match (true) {
            $this->relationLoaded('childrenRecursive') => $this->childrenRecursive,
            $this->relationLoaded('children')          => $this->children,
            default                                    => null,
        };

        return [
            'id'            => $this->id,
            'parent_id'     => $this->parent_id,
            'name'          => $this->name,
            'slug'          => $this->slug,
            'description'   => $this->description,
            'sort_order'    => $this->sort_order,
            'major_species' => $this->major_species ?? [],
            'is_root'       => $this->parent_id === null,
            'species_count' => $this->whenCounted('species'),
            'images'        => ImageResource::collection($this->whenLoaded('images')),

            $this->mergeWhen($children !== null, fn () => [
                'children' => CategoryResource::collection($children),
            ]),
        ];
    }
}
