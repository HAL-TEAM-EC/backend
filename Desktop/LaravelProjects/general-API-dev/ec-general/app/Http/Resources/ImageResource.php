<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * 画像。
 *
 * path は public/ からの相対パス（例: image/fishes/beta-01.jpg）で保持している。
 * public/ がドキュメントルートなので、そのまま URL のパス部分になる。
 *
 * url は APP_URL（または ASSET_URL）を前に付けた配信用の絶対URL。
 * フロントがホスト名を組み立てなくて済むよう、APIから完成形で渡す。
 * 将来 path に外部ストレージの絶対URLが入るようになっても壊れないよう、
 * 既にスキーム付きならそのまま返す。
 *
 * @mixin \App\Models\Image
 */
class ImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'path'       => $this->path,
            'url'        => $this->url(),
            'sort_order' => $this->sort_order,
            'is_primary' => $this->is_primary,
            'alt'        => $this->alt,
        ];
    }

    private function url(): string
    {
        $path = (string) $this->path;

        // 既に絶対URL（外部ストレージなど）ならそのまま返す
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return asset($path);
    }
}
