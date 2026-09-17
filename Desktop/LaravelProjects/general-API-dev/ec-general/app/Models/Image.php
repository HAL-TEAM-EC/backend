<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * 画像のパスを保持する。
 *
 * 実ファイルは public/image/<カテゴリ>/<種族>-NN.jpg に置いてあり、
 * path には public/ からの相対パス（image/fishes/beta-01.jpg）を入れる。
 * public/ がドキュメントルートなので、この値がそのまま URL のパス部分になる。
 * 配信用の絶対URLは ImageResource が asset() で組み立てる。
 *
 * imageable_type には AppServiceProvider の enforceMorphMap で登録した別名
 * （'products' / 'creatures' / 'species'）が入る。フルクラス名は入らない。
 * 新しいモデルに画像を持たせるときは、必ず先に morphMap へ追加すること。
 * 未登録のまま使うと enforceMorphMap が例外を投げて即座に分かる。
 *
 * ポリモーフィックなので FK 制約は張れない。参照先の削除時に画像を消すかは
 * 「画像も削除しますか？」の確認 UI 側で判断する。
 */
class Image extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'imageable_type',
        'imageable_id',
        'path',
        'sort_order',
        'is_primary',
        'alt',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
        ];
    }

    public function imageable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopePrimary(Builder $query): Builder
    {
        return $query->where('is_primary', true);
    }
}
