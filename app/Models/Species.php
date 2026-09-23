<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ベタ、ヒキガエル、ヘラクレスオオカブトなどのレイヤーで種族情報を保持する。
 *
 * description は生態等の詳細、long_comment はスタッフのコメント。
 * recommends はおすすめ度5段階。ユーザーには表示せず、お勧め順の並び替えに使う。
 *
 * @property int|null $recommends 1〜5
 */
class Species extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Str::plural('Species') は偶然 'species' を返すが、単複同形は Laravel の
     * 推論が不安定になりやすいので明示しておく。
     */
    protected $table = 'species';

    /** @var list<string> */
    protected $fillable = [
        'name',
        'category_id',
        'short_comment',
        'description',
        'recommends',
        'long_comment',
    ];

    protected function casts(): array
    {
        return [
            'recommends' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class)->orderBy('growth_stage_order');
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')->orderBy('sort_order');
    }
}
