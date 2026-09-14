<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 注文明細。creature_id は販売後に分割されたレコードを指す。
 *
 * 表示に使うのは product_name と attributes のスナップショットが正。
 * リレーションは管理者が元商品や元個体を辿るためのもので、役割が違う。
 * アクセサで product から名前を引き直すとスナップショットの意味が消えるので絶対にしないこと。
 *
 * 1つのカート行が複数の creature にまたがる場合、明細は複数行に分割される。
 * 同じ order_id で同じ product_id の行が並ぶのは正常な状態。
 *
 * @property array|null $attributes          購入時点の個体特徴スナップショット
 * @property int        $purchase_unit_price 円。base_price + price_adjustment の確定値
 */
class OrderItem extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'order_id',
        'product_id',
        'creature_id',
        'product_name',
        'attributes',
        'quantity',
        'purchase_unit_price',
        'purchase_subtotal',
    ];

    protected function casts(): array
    {
        return [
            'attributes'          => 'array',
            'quantity'            => 'integer',
            'purchase_unit_price' => 'integer',
            'purchase_subtotal'   => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * belongsTo は既定で論理削除済みを除外するため、withTrashed() を組み込む。
     * これがないと商品を論理削除した瞬間に過去の注文明細から商品が消える。
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** 同上。売却済み個体を後から整理しても明細から辿れるようにする */
    public function creature(): BelongsTo
    {
        return $this->belongsTo(Creature::class)->withTrashed();
    }

    /**
     * 購入時点のスナップショットを取り出す。
     *
     * attributes カラムは Eloquent 内部の protected $attributes と名前が衝突する。
     * モデル内部で $this->attributes と書くと「全カラムの生値の配列」を指してしまい
     * カラムの値は取れないので、必ず getAttribute('attributes') 経由で読むこと。
     * （モデル外からの $item->attributes は __get 経由なので正しく動く）
     *
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $value = $this->getAttribute('attributes');

        return is_array($value) ? $value : [];
    }

    /** スナップショットから購入時の grade を取り出す */
    public function purchasedGrade(): ?string
    {
        return $this->snapshot()['grade'] ?? null;
    }
}
