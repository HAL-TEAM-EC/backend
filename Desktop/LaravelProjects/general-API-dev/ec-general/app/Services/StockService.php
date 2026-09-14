<?php

namespace App\Services;

use App\Constants\CreatureStatus;
use App\Models\Creature;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * 在庫の唯一の管理者。
 *
 * quantity / status / is_sold / is_sellable の4つは食い違うと在庫が壊れるため、
 * これらを書き換えてよいのは本クラスの transition() だけとする。
 * コントローラや Observer から直接 UPDATE を投げないこと。
 *
 * 在庫の定義（実装時の唯一の正）:
 *   SELECT product_id, grade, SUM(quantity) FROM creatures
 *   WHERE is_sellable = true AND deleted_at IS NULL
 *   GROUP BY product_id, grade
 *
 * quantity = 0 の履歴レコード、売却済み、死亡、繁殖用の非売個体は
 * すべて is_sellable = false で除外される。条件を増やさないこと。
 */
class StockService
{
    /**
     * 在庫を (product_id, grade) 単位で一括取得する。
     *
     * $product->stock のようなアクセサは作らない。在庫は grade 単位の GROUP BY なので
     * アクセサでは表現できず、一覧ページで確実に N+1 になるため。
     * 一覧では本メソッドで一括取得し、キー付き配列にしてから View に渡すこと。
     *
     * @param  list<int>  $productIds
     * @return Collection<string, int> "productId:grade" => 在庫数
     */
    public function stockMap(array $productIds): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        return Creature::query()
            ->whereIn('product_id', $productIds)
            ->sellable()
            ->selectRaw('product_id, grade, SUM(quantity) as stock')
            ->groupBy('product_id', 'grade')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $this->key((int) $row->product_id, (string) $row->grade) => (int) $row->stock,
            ]);
    }

    /** 単一の (product_id, grade) の在庫数 */
    public function stockFor(int $productId, string $grade): int
    {
        return (int) Creature::query()
            ->where('product_id', $productId)
            ->where('grade', $grade)
            ->sellable()
            ->sum('quantity');
    }

    public function key(int $productId, string $grade): string
    {
        return $productId . ':' . $grade;
    }

    // ------------------------------------------------------------------
    // ロック
    // ------------------------------------------------------------------

    /**
     * creatures を id 昇順でロックして取得する。アプリ内で creatures に
     * 悲観ロックを取る経路はここ一本に限定する。
     *
     * creatures は在庫引き当てで同時アクセスが集中するためデッドロックを起こしやすい。
     * 複数レコードを別々のクエリでロックすると、トランザクションごとにロック取得順が
     * 変わって循環待ちが生まれる。必ず「対象IDを全部集めてから、1回のクエリで
     * id 昇順に」ロックすること。
     *
     * @param  list<int>  $ids
     * @return Collection<int, Creature> id をキーにしたコレクション
     */
    public function lockByIds(array $ids): Collection
    {
        $this->assertInTransaction('lockByIds');

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return collect();
        }

        return Creature::query()
            ->lockByIdAscending($ids)
            ->get()
            ->keyBy('id');
    }

    /** 単一レコードをロックして取得する */
    public function lockById(int $id): ?Creature
    {
        return $this->lockByIds([$id])->get($id);
    }

    // ------------------------------------------------------------------
    // 状態遷移（唯一の更新口）
    // ------------------------------------------------------------------

    /**
     * 在庫に関わる属性を書き換える唯一のメソッド。
     * 変更後の4項目が矛盾していないかを必ず検証してから保存する。
     *
     * @param  array<string, mixed>  $state quantity / status / is_sold / is_sellable のいずれか
     */
    public function transition(Creature $creature, array $state): Creature
    {
        $this->assertInTransaction('transition');

        $allowed = ['quantity', 'status', 'is_sold', 'is_sellable'];
        $unknown = array_diff(array_keys($state), $allowed);
        if ($unknown !== []) {
            throw new LogicException('在庫遷移で扱えない属性です: ' . implode(', ', $unknown));
        }

        $next = [
            'quantity'    => (int) ($state['quantity'] ?? $creature->quantity),
            'status'      => (string) ($state['status'] ?? $creature->status),
            'is_sold'     => (bool) ($state['is_sold'] ?? $creature->is_sold),
            'is_sellable' => (bool) ($state['is_sellable'] ?? $creature->is_sellable),
        ];

        $this->assertConsistent($next);

        return $creature->applyStockState($next);
    }

    /** 売却済みにする。在庫からは外れる */
    public function markSold(Creature $creature): Creature
    {
        return $this->transition($creature, ['is_sold' => true, 'is_sellable' => false]);
    }

    /** 分割済みの履歴レコードにする。quantity を 0 に落として在庫から外す */
    public function markSplit(Creature $creature): Creature
    {
        return $this->transition($creature, ['quantity' => 0, 'is_sellable' => false]);
    }

    /** 販売可能にする。誤販売防止のため明示的に呼ばれたときだけ true になる */
    public function release(Creature $creature): Creature
    {
        return $this->transition($creature, ['is_sellable' => true]);
    }

    /** 販売を止める。死亡・治療・隔離・繁殖用の確保など */
    public function suspend(Creature $creature, string $status = CreatureStatus::HEALTHY): Creature
    {
        return $this->transition($creature, ['status' => $status, 'is_sellable' => false]);
    }

    // ------------------------------------------------------------------

    /**
     * 4項目の整合を検証する。
     *
     * @param  array{quantity:int, status:string, is_sold:bool, is_sellable:bool}  $next
     */
    private function assertConsistent(array $next): void
    {
        if ($next['quantity'] < 0) {
            throw new LogicException('quantity に負値は入れられません。');
        }

        if (! CreatureStatus::isValid($next['status'])) {
            throw new LogicException('未定義の status です: ' . $next['status']);
        }

        if (! $next['is_sellable']) {
            return;
        }

        // ここから先は is_sellable = true にしようとしている場合の検証
        if ($next['quantity'] < 1) {
            throw new LogicException('quantity が 0 のレコードを販売可能にはできません。');
        }

        if ($next['is_sold']) {
            throw new LogicException('売却済みのレコードを販売可能にはできません。');
        }

        if (! CreatureStatus::canBeSellable($next['status'])) {
            throw new LogicException('status が ' . $next['status'] . ' のレコードを販売可能にはできません。');
        }
    }

    /**
     * ロックも状態遷移も、トランザクションの外で行うと意味がない。
     * ロックはコミット時まで保持されて初めて二重販売を防げる。
     */
    private function assertInTransaction(string $operation): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                sprintf('StockService::%s() はトランザクション内で呼ぶ必要があります。', $operation)
            );
        }
    }
}
