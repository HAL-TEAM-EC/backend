<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 「この種のこの成長段階をいくらで売るか」を保持する。個体の管理はすべて Creature 側。
 *
 * 販売価格 = base_price + creatures.price_adjustment。base_price は税込。
 * species_id はセット商品のとき NULL になる。
 *
 * 在庫は $product->stock のようなアクセサにしていない。
 * 在庫は grade 単位の GROUP BY なのでアクセサでは表現できず、
 * 一覧ページで確実に N+1 になる。StockService::stockMap() を使うこと。
 *
 * @property int $base_price 円・税込
 * @property int $moq_number 最小注文数 (minimum order quantity)
 */
class Product extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'species_id',
        'growth_stage_name',
        'growth_stage_order',
        'name',
        'description',
        'admin_note',
        'base_price',
        'moq_number',
    ];

    protected function casts(): array
    {
        return [
            'growth_stage_order' => 'integer',
            'base_price'         => 'integer',
            'moq_number'         => 'integer',
        ];
    }

    // ------------------------------------------------------------------
    // リレーション
    // ------------------------------------------------------------------

    public function species(): BelongsTo
    {
        return $this->belongsTo(Species::class);
    }

    public function creatures(): HasMany
    {
        return $this->hasMany(Creature::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    /**
     * 中間テーブル product_tags はタイムスタンプを持つので withTimestamps() が必須。
     * これがないと attach() 時に created_at が NULL で INSERT されて落ちる。
     * 複合主キーの中間テーブルは Eloquent が苦手なので、専用 Model は作らず Pivot のまま扱う。
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tags')->withTimestamps();
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable')->orderBy('sort_order');
    }

    public function primaryImage(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->where('is_primary', true);
    }

    /** このセット商品を構成する要素（自分がセット親のとき） */
    public function setComponents(): HasMany
    {
        return $this->hasMany(SetSale::class, 'product_id');
    }

    /** 自分を含んでいるセット商品（自分が構成要素のとき） */
    public function includedInSets(): HasMany
    {
        return $this->hasMany(SetSale::class, 'set_product_id');
    }

    /**
     * セットの構成商品そのもの。
     * set_sales は論理削除を持つが belongsToMany は SoftDeletes を見ないので、
     * wherePivotNull('deleted_at') で明示的に除外する。
     */
    public function componentProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'set_sales', 'product_id', 'set_product_id')
            ->withPivot(['quantity', 'deleted_at'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    // ------------------------------------------------------------------
    // スコープ・判定
    // ------------------------------------------------------------------

    public function scopeSets(Builder $query): Builder
    {
        return $query->whereNull('species_id');
    }

    public function scopeSingles(Builder $query): Builder
    {
        return $query->whereNotNull('species_id');
    }

    /** セット商品か（species_id を持たない商品） */
    public function isSet(): bool
    {
        return $this->species_id === null;
    }

    /** 指定数量が最小注文数を満たしているか。判定は在庫の合算値ではなく注文数に対して行う */
    public function satisfiesMinimumOrderQuantity(int $quantity): bool
    {
        return $quantity >= $this->moq_number;
    }
}
