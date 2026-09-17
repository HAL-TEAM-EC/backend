<?php

namespace App\Services;

use App\Constants\CreatureGrade;
use App\Exceptions\CreatureUnavailableException;
use App\Models\Cart;
use App\Models\Creature;
use App\Support\Tax;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * カート操作。
 *
 * 【なぜトランザクションが要るか】
 * carts には UNIQUE を張っていない。creature_id が NULL 可のため MySQL では
 * UNIQUE が重複防止に機能しないからで、同一行の統合はアプリ側の責務になっている。
 * 「既存行を探す」→「見つかれば数量を足す／無ければ作る」は読み取りと書き込みが
 * 分かれているので、間に他のリクエストが割り込むと同じ行が2つできる。
 *
 * SELECT ... FOR UPDATE を使うと、MySQL の REPEATABLE READ では対象が
 * 存在しない場合でもインデックス上のギャップにロックがかかるため、
 * 同じ (product_id, grade) への同時 INSERT を待たせることができる。
 * ただし分離レベルを READ COMMITTED に下げるとギャップロックが効かなくなるので、
 * 保険として mergeDuplicates() を用意してある。
 *
 * 在庫の引き当てはここでは行わない。カート投入時点では在庫を押さえず、
 * 注文確定時にはじめて確定させる方針のため。
 */
class CartService
{
    private const MAX_ATTEMPTS = 3;

    public function __construct(
        private readonly StockService $stock,
        private readonly ShippingService $shipping,
    ) {
    }

    /**
     * カートに入れる。同じ条件の行が既にあれば数量を合算する。
     *
     * @param  int|null  $creatureId 識別個体を名指しで選んだときだけ指定する。
     *                               個体群から数量指定で買う場合は null が正常系
     */
    public function add(
        ?int $userId,
        int $productId,
        string $grade = CreatureGrade::STANDARD,
        ?int $creatureId = null,
        int $quantity = 1,
    ): Cart {
        return DB::transaction(function () use ($userId, $productId, $grade, $creatureId, $quantity) {
            if ($creatureId !== null) {
                $this->assertIdentifiedCreatureIsSelectable($creatureId, $productId, $grade);
            }

            $existing = $this->matchingRows($userId, $productId, $grade, $creatureId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($existing->isNotEmpty()) {
                /** @var Cart $head */
                $head = $existing->first();

                // 既に重複行があるならこの機会に潰す
                $merged = $existing->sum(fn (Cart $cart) => $cart->quantity) + $quantity;
                if ($existing->count() > 1) {
                    Cart::whereIn('id', $existing->skip(1)->pluck('id')->all())->delete();
                }

                // 識別個体は1匹しかいないので数量は常に1に固定する
                $head->update(['quantity' => $creatureId === null ? $merged : 1]);

                return $head;
            }

            return Cart::create([
                'user_id'     => $userId,
                'product_id'  => $productId,
                'grade'       => $grade,
                'creature_id' => $creatureId,
                'quantity'    => $creatureId === null ? $quantity : 1,
            ]);
        }, self::MAX_ATTEMPTS);
    }

    /** 数量を変更する。0以下なら行ごと削除する */
    public function updateQuantity(int $cartId, int $quantity): ?Cart
    {
        return DB::transaction(function () use ($cartId, $quantity) {
            $cart = Cart::query()->whereKey($cartId)->lockForUpdate()->first();

            if ($cart === null) {
                return null;
            }

            if ($quantity < 1) {
                $cart->delete();

                return null;
            }

            // 識別個体を名指ししている行は数量を増やせない
            $cart->update(['quantity' => $cart->isIdentified() ? 1 : $quantity]);

            return $cart;
        }, self::MAX_ATTEMPTS);
    }

    public function remove(int $cartId): void
    {
        Cart::whereKey($cartId)->delete();
    }

    public function clear(?int $userId): void
    {
        Cart::query()->forUser($userId)->delete();
    }

    /**
     * 重複行を統合する。ギャップロックが効かない分離レベルで作られた
     * 重複を後から掃除するための保険。
     */
    public function mergeDuplicates(?int $userId): void
    {
        DB::transaction(function () use ($userId) {
            $rows = Cart::query()->forUser($userId)->orderBy('id')->lockForUpdate()->get();

            $rows->groupBy(fn (Cart $cart) => implode(':', [
                $cart->product_id,
                $cart->grade,
                $cart->creature_id ?? '-',
            ]))->each(function (Collection $group) {
                if ($group->count() < 2) {
                    return;
                }

                /** @var Cart $head */
                $head = $group->first();
                $head->update([
                    'quantity' => $head->isIdentified() ? 1 : $group->sum(fn (Cart $cart) => $cart->quantity),
                ]);

                Cart::whereIn('id', $group->skip(1)->pluck('id')->all())->delete();
            });
        }, self::MAX_ATTEMPTS);
    }

    /**
     * カートの表示に必要な在庫を一括で引く。
     * 行ごとに在庫を数えると N+1 になるので、必ずまとめて取る。
     *
     * @param  Collection<int, Cart>  $rows
     * @return Collection<string, int> "productId:grade" => 在庫数
     */
    public function stockForRows(Collection $rows): Collection
    {
        return $this->stock->stockMap($rows->pluck('product_id')->unique()->all());
    }

    /**
     * カートの内容を、表示に必要な判定付きで取得する。
     *
     * ER図の注記どおり「他の画面に遷移するタイミングで creature の状態が
     * 変わっていないか確認し、変わっていたら注意表示と価格の変更」を行うための材料を作る。
     * ここでの判定はあくまで表示用で、購入可否の確定はロックを取る注文確定時に行う。
     *
     * 各行には以下を載せる（いずれも carts テーブルには存在しない表示専用の属性）。
     *   unit_price      … 現時点の税込単価
     *   available_stock … (product_id, grade) の合算在庫
     *   moq_number      … 最小注文数
     *   is_orderable    … この行単体で注文できるか
     *   alerts          … 注意表示の種別
     *
     * @return Collection<int, Cart>
     */
    public function review(?int $userId): Collection
    {
        $rows = Cart::query()
            ->forUser($userId)
            ->with(['product.species', 'product.images', 'creature.images'])
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return $rows;
        }

        $stockMap = $this->stockForRows($rows);

        foreach ($rows as $row) {
            $alerts  = [];
            $product = $row->product;

            // 商品が取扱終了（論理削除）になっている
            if ($product === null) {
                $row->setAttribute('unit_price', null);
                $row->setAttribute('available_stock', 0);
                $row->setAttribute('moq_number', null);
                $row->setAttribute('is_orderable', false);
                $row->setAttribute('alerts', ['product_unavailable']);

                continue;
            }

            $creature = $row->creature;

            // 名指しした個体が売れた・販売停止になった。grade は残っているので
            // 代替候補の探索自体は続けられる
            if ($row->creature_id !== null
                && ($creature === null || $creature->is_sold || ! $creature->is_sellable)) {
                $alerts[] = 'creature_unavailable';
            }

            $adjustment = ($creature !== null && $creature->is_sellable && ! $creature->is_sold)
                ? $creature->price_adjustment
                : 0;
            $unitPrice = $product->base_price + $adjustment;

            $stock = (int) ($stockMap->get($this->stock->key($product->id, $row->grade)) ?? 0);

            if ($stock < $row->quantity) {
                $alerts[] = 'out_of_stock';
            }

            if (! $product->satisfiesMinimumOrderQuantity($row->quantity)) {
                $alerts[] = 'below_moq';
            }

            $row->setAttribute('unit_price', $unitPrice);
            $row->setAttribute('available_stock', $stock);
            $row->setAttribute('moq_number', $product->moq_number);
            $row->setAttribute('is_orderable', $alerts === []);
            $row->setAttribute('alerts', $alerts);
        }

        return $rows;
    }

    /**
     * カート全体の合計。注文確定前の見積もり表示に使う。
     *
     * @param  Collection<int, Cart>  $rows review() の戻り値
     * @return array{subtotal:int, shipping_fee:int, total:int, tax_amount:int, orderable:bool}
     */
    public function summarise(Collection $rows, ?string $prefecture = null): array
    {
        $subtotal = 0;
        foreach ($rows as $row) {
            $subtotal += (int) ($row->unit_price ?? 0) * $row->quantity;
        }

        $shippingFee = $this->shipping->feeFor($subtotal, $prefecture);
        $total       = $subtotal + $shippingFee;

        return [
            'subtotal'     => $subtotal,
            'shipping_fee' => $shippingFee,
            'total'        => $total,
            'tax_amount'   => Tax::includedIn($total),
            'orderable'    => $rows->isNotEmpty()
                && $rows->every(fn (Cart $row) => $row->is_orderable === true),
        ];
    }

    /**
     * 名指しで選ばれた個体が本当に選べるかを確認する。
     * ここでの確認はあくまで画面表示用。実際の可否は注文確定時に
     * ロックを取ってから再判定するので、ここを通っても購入が保証されるわけではない。
     */
    private function assertIdentifiedCreatureIsSelectable(int $creatureId, int $productId, string $grade): void
    {
        $creature = Creature::find($creatureId);

        if ($creature === null) {
            throw new CreatureUnavailableException($creatureId, '個体が見つかりません');
        }

        if ($creature->product_id !== $productId || $creature->grade !== $grade) {
            throw new CreatureUnavailableException($creatureId, '商品またはグレードが一致しません');
        }

        if (! $creature->is_sellable || $creature->is_sold) {
            throw new CreatureUnavailableException($creatureId, '販売可能な状態ではありません');
        }
    }

    private function matchingRows(?int $userId, int $productId, string $grade, ?int $creatureId): \Illuminate\Database\Eloquent\Builder
    {
        return Cart::query()
            ->forUser($userId)
            ->where('product_id', $productId)
            ->where('grade', $grade)
            ->when(
                $creatureId === null,
                fn ($query) => $query->whereNull('creature_id'),
                fn ($query) => $query->where('creature_id', $creatureId),
            );
    }
}
