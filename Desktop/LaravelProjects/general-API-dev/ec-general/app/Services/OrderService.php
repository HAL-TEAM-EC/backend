<?php

namespace App\Services;

use App\Constants\OrderStatus;
use App\Exceptions\CreatureUnavailableException;
use App\Exceptions\EmptyCartException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\MinimumOrderQuantityException;
use App\Exceptions\ProductUnavailableException;
use App\Models\Cart;
use App\Models\Creature;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\Tax;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 注文確定。このアプリで最も競合が激しい処理。
 *
 * 【なぜトランザクションと悲観ロックが要るか】
 * カート投入時に在庫の引き当てを行わない方針なので、在庫が確定するのは
 * 注文確定の瞬間だけになる。つまりここが二重販売を防ぐ唯一の砦であり、
 * 「在庫を数える」→「個体を分割する」→「売却済みにする」の一連が
 * 他トランザクションから割り込まれない状態で実行されなければならない。
 *
 * 共有ロック（在庫数の読み取りだけ）では足りない。同時に走った2つの注文が
 * 同じ在庫数を読んで両方とも「足りる」と判断し、両方が売ってしまうため、
 * 読み取りの時点で FOR UPDATE の排他ロックが必要になる。
 *
 * 【なぜ id 昇順なのか】
 * 1回の注文が複数商品・複数個体にまたがるため、ロック対象は常に複数行になる。
 * 取得順がトランザクションごとに違うと循環待ちが起きてデッドロックする。
 *   A: creature 10 をロック → creature 25 を待つ
 *   B: creature 25 をロック → creature 10 を待つ
 * そこで「対象IDを全部集めてから、1回のクエリで id 昇順にまとめてロックする」
 * という順序をアプリ全体で統一する。ロック取得は StockService::lockByIds() 一本に限定。
 * カート行 → 個体、というテーブル間のロック順序も全経路で揃えている。
 */
class OrderService
{
    /** デッドロック検知時の再試行回数 */
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly StockService $stock,
        private readonly CreatureService $creatures,
        private readonly ShippingService $shipping,
    ) {
    }

    /**
     * カートの内容から注文を確定する。
     *
     * 送料は小計が確定してからでないと決まらない（一定額以上で無料になるため）ので、
     * 注文レコードは 0 で作っておき、明細を入れ終わってから金額をまとめて確定させる。
     *
     * @param  array<string, mixed>  $shipping          配送先。orders のスナップショット項目
     * @param  int|null              $shippingFeeOverride 送料を明示指定する場合のみ
     */
    public function place(?int $userId, array $shipping, string $paymentMethod, ?int $shippingFeeOverride = null): Order
    {
        return DB::transaction(function () use ($userId, $shipping, $paymentMethod, $shippingFeeOverride) {
            // --- 1. カート行をロックする。二重サブミットをここで止める ---
            $cartRows = Cart::query()
                ->forUser($userId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($cartRows->isEmpty()) {
                throw new EmptyCartException('カートが空です。');
            }

            // --- 2. 引き当て候補になりうる個体のIDを、ロックを取らずに全部集める ---
            // ここはまだ他トランザクションが変更できる。あくまで候補の洗い出しであり、
            // 実際の可否判定はロック取得後に必ずやり直す。
            $candidateIds = [];
            foreach ($cartRows as $row) {
                $candidateIds = array_merge($candidateIds, $this->candidateIdsFor($row));
            }

            // --- 3. 集めたIDを1回のクエリで id 昇順にまとめてロックする ---
            // 分割して複数回ロックを取りに行かないこと。順序が崩れてデッドロックする
            $locked = $this->stock->lockByIds($candidateIds);

            $products = Product::query()
                ->whereIn('id', $cartRows->pluck('product_id')->unique()->all())
                ->get()
                ->keyBy('id');

            $order = $this->createOrder($userId, $shipping, $paymentMethod);

            // --- 4. カート行ごとに引き当てて明細を作る ---
            $subtotal = 0;
            foreach ($cartRows as $row) {
                // 取扱終了（論理削除）になった商品はここで弾く
                $product = $products->get($row->product_id);
                if ($product === null) {
                    throw new ProductUnavailableException($row->product_id);
                }

                $subtotal += $this->fulfil($order, $row, $product, $locked);
            }

            // --- 5. 金額を確定する。送料は小計が決まってからでないと出せない ---
            $shippingFee = $shippingFeeOverride
                ?? $this->shipping->feeFor($subtotal, $shipping['shipping_prefecture'] ?? null);
            $total = $subtotal + $shippingFee;

            $order->forceFill([
                'subtotal'     => $subtotal,
                'shipping_fee' => $shippingFee,
                'total_price'  => $total,
                'tax_amount'   => Tax::includedIn($total),
            ])->save();

            // --- 6. 確定したカート行を破棄する ---
            Cart::whereIn('id', $cartRows->pluck('id')->all())->delete();

            return $order->load('items');
        }, self::MAX_ATTEMPTS);
    }

    /**
     * カート1行を引き当てて明細を作り、小計を返す。
     *
     * 1つのカート行が複数の個体にまたがる場合、明細は複数行に分割される。
     * 同じ order_id で同じ product_id の行が並ぶのは正常な状態。
     *
     * @param  Collection<int, Creature>  $locked ロック済みの個体
     */
    private function fulfil(Order $order, Cart $row, Product $product, Collection $locked): int
    {
        // 最小注文数の判定は注文数に対して行う
        if (! $product->satisfiesMinimumOrderQuantity($row->quantity)) {
            throw new MinimumOrderQuantityException($product->id, $row->quantity, $product->moq_number);
        }

        $pool = $this->usablePool($row, $locked);

        // 在庫判定はレコード単位ではなく合算値に対して行う。
        // 6 と 4 に分割されている状態を「10 が無い」と誤判定しないこと
        $available = $pool->sum(fn (Creature $creature) => $creature->quantity);
        if ($available < $row->quantity) {
            throw new InsufficientStockException($product->id, $row->grade, $row->quantity, $available);
        }

        $remaining = $row->quantity;
        $subtotal  = 0;

        foreach ($pool as $creature) {
            if ($remaining < 1) {
                break;
            }

            $take = min($creature->quantity, $remaining);

            // 全量なら分割せずそのレコードを売却済みにする。
            // 一部なら売却分と在庫残に分割し、明細は売却分のレコードを指す
            $allocated = $this->creatures->allocateForSale($creature, $take);
            /** @var Creature $sold */
            $sold = $allocated['sold'];

            // 分割で生まれた在庫残も、このトランザクションが作ったものなので
            // 実質ロック済み。同じ (product_id, grade) のカート行が複数ある場合に
            // 引き当て対象から漏れないよう、ロック済み集合へ加えておく
            if ($allocated['remaining'] !== null) {
                $locked->put($allocated['remaining']->id, $allocated['remaining']);
            }

            $unitPrice = $product->base_price + $sold->price_adjustment;
            $lineTotal = $unitPrice * $take;

            OrderItem::create([
                'order_id'            => $order->id,
                'product_id'          => $product->id,
                'creature_id'         => $sold->id,
                // 表示に使うのはこのスナップショット。後から product を引き直さないこと
                'product_name'        => $product->name,
                'attributes'          => [
                    'grade'              => $sold->grade,
                    'gender'             => $sold->gender,
                    'status'             => $sold->status,
                    'price_adjustment'   => $sold->price_adjustment,
                    'growth_stage_name'  => $product->growth_stage_name,
                ],
                'quantity'            => $take,
                'purchase_unit_price' => $unitPrice,
                'purchase_subtotal'   => $lineTotal,
            ]);

            $subtotal  += $lineTotal;
            $remaining -= $take;
        }

        return $subtotal;
    }

    /**
     * ロック取得後に、実際に引き当ててよい個体だけを優先順位順に並べ直す。
     *
     * 候補を集めた時点と現在とでは状態が変わっている可能性があるため、
     * ロックを取ったあとの値で必ず判定し直す。ここを省くと
     * 「候補を集めた直後に他の注文が確定した個体」を二重に売ってしまう。
     *
     * @param  Collection<int, Creature>  $locked
     * @return Collection<int, Creature>
     */
    private function usablePool(Cart $row, Collection $locked): Collection
    {
        // 名指しで選ばれた個体を最優先にする
        $named = null;
        if ($row->creature_id !== null) {
            $named = $locked->get($row->creature_id);

            if ($named === null) {
                throw new CreatureUnavailableException($row->creature_id, '個体が見つかりません');
            }

            if (! $this->isUsable($named, $row)) {
                // 売れてしまった場合でも grade があるので代替候補の探索は続行できる。
                // ただし「この個体を買う」という指定は満たせないため、ここでは明示的に失敗させる
                throw new CreatureUnavailableException($row->creature_id, '既に販売済みか販売停止です');
            }
        }

        $pool = $locked
            ->filter(fn (Creature $creature) => $this->isUsable($creature, $row))
            // 先入れ先出し。古い個体から出荷する。これが引き当ての優先順位の唯一の定義
            ->sortBy([['created_at', 'asc'], ['id', 'asc']])
            ->values();

        if ($named !== null) {
            $pool = $pool->reject(fn (Creature $creature) => $creature->id === $named->id)
                ->prepend($named)
                ->values();
        }

        return $pool;
    }

    /** ロック後の値で、このカート行に引き当ててよい個体かを判定する */
    private function isUsable(Creature $creature, Cart $row): bool
    {
        return $creature->product_id === $row->product_id
            && $creature->grade === $row->grade
            && $creature->is_sellable
            && ! $creature->is_sold
            && $creature->quantity > 0
            && $creature->deleted_at === null;
    }

    /**
     * 引き当て候補のIDを洗い出す。ロックはここでは取らない。
     *
     * @return list<int>
     */
    private function candidateIdsFor(Cart $row): array
    {
        $ids = Creature::query()
            ->where('product_id', $row->product_id)
            ->where('grade', $row->grade)
            ->sellable()
            ->inStock()
            ->orderBy('created_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($row->creature_id !== null) {
            $ids[] = $row->creature_id;
        }

        return array_map('intval', $ids);
    }

    /** @param  array<string, mixed>  $shipping */
    private function createOrder(?int $userId, array $shipping, string $paymentMethod): Order
    {
        return Order::create([
            'order_number'           => $this->generateOrderNumber(),
            'user_id'                => $userId,
            'payment_method'         => $paymentMethod,
            'status'                 => OrderStatus::PENDING,
            'subtotal'               => 0,
            'shipping_fee'           => 0,
            'total_price'            => 0,
            'tax_amount'             => 0,
            'shipping_name'          => $shipping['shipping_name'],
            'shipping_name_kana'     => $shipping['shipping_name_kana'] ?? null,
            'shipping_postal_code'   => $shipping['shipping_postal_code'],
            'shipping_prefecture'    => $shipping['shipping_prefecture'],
            'shipping_city'          => $shipping['shipping_city'],
            'shipping_address_line1' => $shipping['shipping_address_line1'],
            'shipping_address_line2' => $shipping['shipping_address_line2'] ?? null,
            'shipping_phone'         => $shipping['shipping_phone'],
            'note'                   => $shipping['note'] ?? null,
        ]);
    }

    /**
     * 注文番号を採番する。
     *
     * 連番にすると採番のために orders を走査してロックすることになり、
     * ギャップロックでデッドロックの当たり判定を広げてしまう。
     * ランダム接尾辞にして orders 側のロックを増やさない方針にしている。
     * 万一衝突しても UNIQUE (order_number) が最後の砦になる。
     */
    private function generateOrderNumber(): string
    {
        return sprintf('ORD-%s-%s', now()->format('Ymd'), strtoupper(Str::random(8)));
    }
}
