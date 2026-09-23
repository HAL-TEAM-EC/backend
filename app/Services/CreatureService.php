<?php

namespace App\Services;

use App\Constants\CreatureGrade;
use App\Constants\CreatureOrigin;
use App\Constants\CreatureStatus;
use App\Exceptions\InvalidSplitException;
use App\Models\Creature;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * 個体台帳（creatures）の操作。
 *
 * 親子関係にあるレコードの quantity 総量は常に一定でなければならない。
 * この不変条件は DB 制約では表現できず、アプリケーションでしか守れない。
 * 親を 0 にする更新と子レコードの作成が原子的でないと台帳が壊れるので、
 * 分割は必ずトランザクション＋悲観ロックの中で行う。
 */
class CreatureService
{
    /** デッドロック検知時の再試行回数。Laravel が自動でリトライする */
    private const MAX_ATTEMPTS = 3;

    public function __construct(private readonly StockService $stock)
    {
    }

    /**
     * 仕入・繁殖の起点となるレコードを作る（parent_id = null）。
     *
     * 誤販売防止のため is_sellable は false のまま作る。
     * 販売可にするのは検品後に StockService::release() を明示的に呼んだときだけ。
     *
     * @param  array<string, mixed>  $attributes
     */
    public function intake(Product $product, int $quantity, array $attributes = []): Creature
    {
        if ($quantity < 1) {
            throw new InvalidSplitException('仕入数量は1以上である必要があります。');
        }

        return DB::transaction(fn () => Creature::create([
            'parent_id'        => null,
            'product_id'       => $product->id,
            'quantity'         => $quantity,
            'grade'            => $attributes['grade'] ?? CreatureGrade::STANDARD,
            'price_adjustment' => $attributes['price_adjustment'] ?? 0,
            'status'           => $attributes['status'] ?? CreatureStatus::HEALTHY,
            'origin'           => $attributes['origin'] ?? CreatureOrigin::PURCHASED,
            'gender'           => $attributes['gender'] ?? null,
            'comment'          => $attributes['comment'] ?? null,
        ]));
    }

    /**
     * 個体を分割する。外部から呼ぶときの入口。
     *
     * 親をロックしてから、分割数量の合計が親の quantity と一致することを検証し、
     * 子レコードの作成と親の 0 化を1つのトランザクションで行う。
     * lockForUpdate() がないと、注文確定が同時に2件来たときに同じ個体を二重に売る。
     * 引き当てを行わない方針なので、ここが二重販売を防ぐ唯一の砦になる。
     *
     * @param  list<array<string, mixed>>  $splits 各要素に quantity と任意の属性上書き
     * @return Collection<int, Creature> 作成された子レコード
     */
    public function split(int $creatureId, array $splits): Collection
    {
        return DB::transaction(function () use ($creatureId, $splits) {
            $parent = $this->stock->lockById($creatureId);

            if ($parent === null) {
                throw new InvalidSplitException('分割対象の個体が見つかりません。ID: ' . $creatureId);
            }

            return $this->splitLocked($parent, $splits);
        }, self::MAX_ATTEMPTS);
    }

    /**
     * ロック済みの親を分割する。
     *
     * 呼び出し側が既にトランザクションを開始し、かつ $parent の行ロックを
     * 保持していることが前提。注文確定のように複数個体をまとめて id 昇順で
     * ロックしたあとから呼ぶために分けてある。
     * ここで改めてロックを取りに行くと、取得順が昇順でなくなりデッドロックの原因になる。
     *
     * @param  list<array<string, mixed>>  $splits
     * @return Collection<int, Creature>
     */
    public function splitLocked(Creature $parent, array $splits): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('splitLocked() はトランザクション内で呼ぶ必要があります。');
        }

        $this->assertValidSplits($parent, $splits);

        $children = collect($splits)->map(function (array $split) use ($parent) {
            $child = Creature::create([
                'parent_id'        => $parent->id,
                'product_id'       => $split['product_id'] ?? $parent->product_id,
                'quantity'         => (int) $split['quantity'],
                'grade'            => $split['grade'] ?? $parent->grade,
                'price_adjustment' => $split['price_adjustment'] ?? $parent->price_adjustment,
                'status'           => $split['status'] ?? $parent->status,
                'origin'           => $split['origin'] ?? $parent->origin,
                'gender'           => $split['gender'] ?? $parent->gender,
                'comment'          => $split['comment'] ?? null,
            ]);

            // is_sold / is_sellable は fillable に無く INSERT 文にも乗らないため、
            // 作成直後のインスタンスには値が入っていない。DB の既定値を読み直す
            return $child->refresh();
        });

        // 子の is_sellable は既定で false。販売可にするものだけ明示的に開放する
        foreach ($children as $index => $child) {
            if (($splits[$index]['is_sellable'] ?? false) === true) {
                $this->stock->release($child);
            }
        }

        // 親は quantity = 0 の履歴レコードになる。子の作成と同一トランザクション内で行う
        $this->stock->markSplit($parent);

        return $children;
    }

    /**
     * 販売のために必要数だけ切り出す。
     *
     * 全量を売るなら分割せず、そのレコード自体を売却済みにする。
     * 一部だけ売るなら「売却分」と「残りの在庫分」に分割し、売却分を返す。
     * order_items.creature_id は、この売却分のレコードを指す。
     *
     * 呼び出し側がトランザクションと $creature のロックを保持していること。
     *
     * @return array{sold: Creature, remaining: Creature|null}
     */
    public function allocateForSale(Creature $creature, int $quantity): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('allocateForSale() はトランザクション内で呼ぶ必要があります。');
        }

        if ($quantity < 1 || $quantity > $creature->quantity) {
            throw new InvalidSplitException(sprintf(
                '引き当て数量が不正です。個体ID %d / 在庫 %d / 要求 %d',
                $creature->id,
                $creature->quantity,
                $quantity,
            ));
        }

        if ($quantity === $creature->quantity) {
            $this->stock->markSold($creature);

            return ['sold' => $creature, 'remaining' => null];
        }

        $remainingQuantity = $creature->quantity - $quantity;

        $children = $this->splitLocked($creature, [
            ['quantity' => $quantity, 'comment' => '販売により分割。'],
            ['quantity' => $remainingQuantity, 'is_sellable' => true],
        ]);

        /** @var Creature $sold */
        $sold = $children[0];
        $this->stock->markSold($sold);

        return ['sold' => $sold, 'remaining' => $children[1]];
    }

    /**
     * 死亡を記録する。
     * 一部だけ死んだ場合は「死亡分」と「生存分」に分割する。
     */
    public function recordDeath(int $creatureId, int $count, ?string $comment = null): Creature
    {
        return DB::transaction(function () use ($creatureId, $count, $comment) {
            $creature = $this->stock->lockById($creatureId);

            if ($creature === null) {
                throw new InvalidSplitException('対象の個体が見つかりません。ID: ' . $creatureId);
            }

            if ($count < 1 || $count > $creature->quantity) {
                throw new InvalidSplitException(sprintf(
                    '死亡数が不正です。個体ID %d / 在庫 %d / 指定 %d',
                    $creature->id,
                    $creature->quantity,
                    $count,
                ));
            }

            if ($count === $creature->quantity) {
                $this->stock->transition($creature, [
                    'status'      => CreatureStatus::DEAD,
                    'is_sellable' => false,
                ]);

                return $creature;
            }

            $children = $this->splitLocked($creature, [
                ['quantity' => $count, 'status' => CreatureStatus::DEAD, 'comment' => $comment],
                ['quantity' => $creature->quantity - $count, 'is_sellable' => true],
            ]);

            return $children[0];
        }, self::MAX_ATTEMPTS);
    }

    /**
     * @param  list<array<string, mixed>>  $splits
     */
    private function assertValidSplits(Creature $parent, array $splits): void
    {
        if (count($splits) < 2) {
            throw new InvalidSplitException('分割は2つ以上に分ける場合にのみ行えます。');
        }

        $quantities = array_map(static fn (array $s) => (int) ($s['quantity'] ?? 0), $splits);

        foreach ($quantities as $quantity) {
            if ($quantity < 1) {
                throw new InvalidSplitException('分割後の数量は1以上である必要があります。');
            }
        }

        // 親子の quantity 総量は常に一定。ここが台帳の不変条件
        $sum = array_sum($quantities);
        if ($sum !== $parent->quantity) {
            throw new InvalidSplitException(sprintf(
                '分割数量の合計が親と一致しません。親ID %d / 親の数量 %d / 分割合計 %d',
                $parent->id,
                $parent->quantity,
                $sum,
            ));
        }
    }
}
