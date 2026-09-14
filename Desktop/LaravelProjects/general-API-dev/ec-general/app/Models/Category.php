<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * parent_id でテーブル内に階層構造を作る。
 * slug はカテゴリ検索時の URL の見た目。major_species は代表例の配列。
 */
class Category extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'parent_id',
        'name',
        'description',
        'slug',
        'sort_order',
        'major_species',
    ];

    protected function casts(): array
    {
        return [
            'major_species' => 'array',
            'sort_order'    => 'integer',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    /** 子孫をまとめて引く。階層が深い場合に N+1 を避けるために使う */
    public function descendants(): HasMany
    {
        return $this->children()->with('descendants');
    }

    public function species(): HasMany
    {
        return $this->hasMany(Species::class);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    public function isRoot(): bool
    {
        return $this->parent_id === null;
    }
}
