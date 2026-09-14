<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * セット販売の構成定義。
 * product_id がセット親、set_product_id が構成要素。
 *
 * product_id != set_product_id の検証はアプリ側の責務（循環の防止）。
 * DB 側に CHECK 制約は張っていないので SetSaleService 経由で登録すること。
 */
class SetSale extends Model
{
    use HasFactory;
    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'product_id',
        'set_product_id',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    /** セット親 */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** 構成要素 */
    public function setProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'set_product_id');
    }
}
