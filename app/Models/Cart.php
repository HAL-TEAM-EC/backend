<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * カート。独立した API サーバーとして開発するため DB をストレージにしている。
 *
 * creature_id が NULL なのは異常ではなく通常系。
 *   quantity >= 2 の個体群から「何匹買う」 → NULL。注文確定時に (product_id, grade) から解決する
 *   quantity = 1 の識別個体を名指しで選択   → その creature の id を格納
 *
 * grade はどちらのケースでも必ず入れる。creature_id が入っている場合も、
 * その個体が売れてしまったときの代替候補探索に grade を使うため。
 *
 * user_id は外部の認証 API サーバーが持つ ID。このDBに users テーブルは無いので
 * belongsTo(User::class) は書かない。書くと実行時に落ちる。
 *
 * @property int|null $user_id     外部システムの ID。FK 制約なし
 * @property int|null $creature_id NULL は個体群からの数量指定という正常系
 */
class Cart extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'product_id',
        'grade',
        'creature_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** null を返すのが正常系。View 側で必ず null 前提の分岐を入れること */
    public function creature(): BelongsTo
    {
        return $this->belongsTo(Creature::class);
    }

    /** 識別個体を名指しで選んだ行かどうか */
    public function isIdentified(): bool
    {
        return $this->creature_id !== null;
    }

    public function scopeForUser(Builder $query, ?int $userId): Builder
    {
        return $userId === null
            ? $query->whereNull('user_id')
            : $query->where('user_id', $userId);
    }
}
