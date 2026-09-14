<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * 商品に付ける色分けタグ。論理削除は持たない。
 *
 * @property string $color_code #RRGGBB 形式
 */
class Tag extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'color_code',
        'slug',
    ];

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_tags')->withTimestamps();
    }
}
