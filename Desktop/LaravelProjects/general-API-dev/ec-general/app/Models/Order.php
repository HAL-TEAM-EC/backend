<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 注文。購入時の顧客情報・配送先・価格をその時点のスナップショットとして保存する。
 *
 * 論理削除は持たない。キャンセルは status = 'cancelled' で表現する。
 * 注文確定日時は created_at に一本化してあり、order_date カラムは存在しない。
 *
 * user_id は外部の認証 API サーバーが持つ ID。このDBに users テーブルは無いので
 * belongsTo(User::class) は書かない。NULL はゲスト注文。
 *
 * @property int      $subtotal     円・税込
 * @property int      $total_price  円・税込。subtotal + shipping_fee
 * @property int      $tax_amount   円。base_price が税込なので内税額（内訳表示用）
 * @property int|null $user_id      外部システムの ID。FK 制約なし
 */
class Order extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'order_number',
        'user_id',
        'payment_method',
        'status',
        'subtotal',
        'shipping_fee',
        'total_price',
        'tax_amount',
        'shipping_name',
        'shipping_name_kana',
        'shipping_postal_code',
        'shipping_prefecture',
        'shipping_city',
        'shipping_address_line1',
        'shipping_address_line2',
        'shipping_phone',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'subtotal'     => 'integer',
            'shipping_fee' => 'integer',
            'total_price'  => 'integer',
            'tax_amount'   => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeForUser(Builder $query, ?int $userId): Builder
    {
        return $userId === null
            ? $query->whereNull('user_id')
            : $query->where('user_id', $userId);
    }

    public function scopeWithStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }
}
