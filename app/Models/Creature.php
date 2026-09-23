<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * 商品の最小識別単位。UTXO モデルで台帳のように積み上がる。
 *
 * 100の卵から50が孵化して50が死んだなら、生存50と死亡50の2レコードを作り、
 * 元の100のレコードは quantity = 0 に落とす。よって親子関係にある
 * レコードの quantity 総量は常に一定に保たれる。quantity = 0 は単なる履歴。
 *
 * quantity = 1 … 完全に識別された個体（赤色の成魚ベタ、など）
 * quantity >= 2 … 識別不要な個体群（卵20個、見た目が同じグッピー、など）
 *
 * @property int      $quantity         0 も有効値。分割済みの履歴レコードを表す
 * @property string   $grade            NOT NULL。carts.grade との照合キー
 * @property int      $price_adjustment 符号付き。値引きで負値が入るため abs() をかけないこと
 * @property bool     $is_sold
 * @property bool     $is_sellable
 */
class Creature extends Model
{
    use HasFactory;
    use SoftDeletes;

    /**
     * is_sold / is_sellable は意図的に除外している。
     * この2つを書き換えてよいのは StockService の単一メソッドだけで、
     * fillable に入れると Creature::create($request->validated()) で素通りしてしまう。
     *
     * @var list<string>
     */
    protected $fillable = [
        'parent_id',
        'product_id',
        'quantity',
        'grade',
        'price_adjustment',
        'status',
        'origin',
        'gender',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'quantity'         => 'integer',
            'price_adjustment' => 'integer',
            'is_sold'          => 'boolean',
            'is_sellable'      => 'boolean',
        ];
    }

    // ------------------------------------------------------------------
    // リレーション
    // ------------------------------------------------------------------

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** 分割元。NULL は仕入・繁殖の起点であることを意味する */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** 分割で生まれたレコード */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function images(): MorphMany
    {
        return $this->morphMany(Image::class, 'imageable');
    }

    public function primaryImage(): MorphOne
    {
        return $this->morphOne(Image::class, 'imageable')->where('is_primary', true);
    }

    // ------------------------------------------------------------------
    // スコープ
    //
    // グローバルスコープにはしない。is_sellable や quantity > 0 を
    // グローバルスコープにすると、管理画面から死亡個体も履歴も見えなくなる。
    // withoutGlobalScope() の書き忘れが静かにデータを隠すので追跡が困難になる。
    // ------------------------------------------------------------------

    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('is_sellable', true);
    }

    public function scopeSold(Builder $query): Builder
    {
        return $query->where('is_sold', true);
    }

    /** quantity = 0 の履歴レコードを除く。必要な画面でだけ明示的に呼ぶこと */
    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('quantity', '>', 0);
    }

    public function scopeOfGrade(Builder $query, string $grade): Builder
    {
        return $query->where('grade', $grade);
    }

    /**
     * 複数レコードを id 昇順でロックする。
     * creatures は同時アクセスが集中してデッドロックを起こしやすいため、
     * ロック順序は必ず id 昇順に統一する。アプリ内の creatures へのロックは
     * 例外なくこのスコープ経由で取得すること。
     *
     * @param  list<int>  $ids
     */
    public function scopeLockByIdAscending(Builder $query, array $ids): Builder
    {
        $ids = array_values(array_unique($ids, SORT_NUMERIC));
        sort($ids, SORT_NUMERIC);

        return $query->whereIn('id', $ids)->orderBy('id')->lockForUpdate();
    }

    // ------------------------------------------------------------------
    // 判定
    // ------------------------------------------------------------------

    /** 完全に識別された個体か（名指しで買える個体か） */
    public function isIdentified(): bool
    {
        return $this->quantity === 1;
    }

    /** 分割済みで、もはや実体を持たない履歴レコードか */
    public function isHistory(): bool
    {
        return $this->quantity === 0;
    }

    public function hasBeenSplit(): bool
    {
        return $this->children()->exists();
    }

    // ------------------------------------------------------------------
    // 状態遷移
    //
    // quantity / status / is_sold / is_sellable の4つは食い違うと在庫が壊れる。
    // 以下は StockService からのみ呼ぶこと。コントローラや Observer から
    // 直接呼んだり、直接 UPDATE を投げたりしないこと。
    // fillable を通さないことで「意図的に迂回している」ことを見えるようにしている。
    // ------------------------------------------------------------------

    /**
     * 在庫に関わる属性を書き換える唯一の入口。
     *
     * @internal StockService::transition() 専用。他から呼ばない。
     * @param  array<string, mixed>  $state
     */
    public function applyStockState(array $state): static
    {
        $this->forceFill($state)->save();

        return $this;
    }

    /**
     * 売却済みにする。
     *
     * @internal StockService 経由で呼ぶこと。
     */
    public function markAsSold(): void
    {
        $this->forceFill(['is_sold' => true, 'is_sellable' => false])->save();
    }

    /**
     * 分割済みの履歴レコードにする。quantity を 0 に落とし在庫から外す。
     *
     * @internal StockService 経由で呼ぶこと。
     */
    public function markAsSplit(): void
    {
        $this->forceFill(['quantity' => 0, 'is_sellable' => false])->save();
    }
}
