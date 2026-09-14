<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * UTXO モデルに沿った個体レコードを生成する。
 *
 * - 起点となるレコード（parent_id = null）18件に対し、分割で生まれた子孫を78件作る（計96件）。
 * - 分割した親は quantity = 0 / is_sellable = false に更新する。よって親子の quantity 総量は常に一定。
 * - ER図の「100の卵から50が孵化して50が死んだ」に合わせ、分割時に生存側だけ次の成長段階の
 *   product へ引き継ぐケースを混ぜている（死んだ側は卵のままの product を指す）。
 * - 在庫は SUM(quantity) WHERE is_sellable = true で算出される前提。
 */
class CreatureSeeder extends Seeder
{
    /** 生成するレコードの総数 */
    private const TARGET = 96;

    /** グレードごとの価格調整額（円） */
    private const GRADE_ADJUSTMENT = ['standard' => 0, 'large' => 300, 'premium' => 1500];

    public function run(): void
    {
        $clock = Carbon::create(2026, 3, 1, 9, 0, 0);

        $products = DB::table('products')
            ->whereNotNull('species_id')
            ->whereNull('deleted_at')
            ->orderBy('species_id')
            ->orderBy('growth_stage_order')
            ->get(['id', 'species_id']);

        // 同一種族の「次の成長段階」の商品を引けるようにする
        $nextProduct = [];
        $firstOfSpecies = [];
        $lastOfSpecies  = [];
        foreach ($products->groupBy('species_id') as $rows) {
            $rows = $rows->values();
            $firstOfSpecies[] = $rows[0]->id;
            $lastOfSpecies[]  = $rows[$rows->count() - 1]->id;
            for ($k = 0; $k < $rows->count() - 1; $k++) {
                $nextProduct[$rows[$k]->id] = $rows[$k + 1]->id;
            }
        }

        $total = 0;
        $queue = [];

        // ---- 起点1: 識別不要な個体群（卵・稚魚など）12件 ----
        $groupQuantities = [60, 45, 30, 80, 24, 50, 36, 20, 40, 28, 55, 32];
        foreach ($groupQuantities as $n => $quantity) {
            $productId = $firstOfSpecies[$n * 3];
            $id = $this->insert([
                'parent_id'        => null,
                'product_id'       => $productId,
                'quantity'         => $quantity,
                'grade'            => 'standard',
                'price_adjustment' => 0,
                'status'           => 'healthy',
                'origin'           => $n % 3 === 2 ? 'bred_in_house' : 'purchased',
                'gender'           => null,
                'comment'          => '入荷ロット。個体識別は行わない。',
                'is_sold'          => false,
                'is_sellable'      => true,
                'created_at'       => (clone $clock)->addHours($total),
            ]);
            $total++;
            $queue[] = ['id' => $id, 'product_id' => $productId, 'quantity' => $quantity, 'grade' => 'standard'];
        }

        // ---- 起点2: 完全に識別された個体（quantity = 1）6件 ----
        $identified = [
            [35, 'premium',  'healthy',    true,  false, 'male',    'ヒレの伸びが良い選抜個体。'],
            [37, 'large',    'healthy',    true,  false, 'female',  '同ロットで最も大きい個体。'],
            [39, 'standard', 'healthy',    true,  false, 'unknown', '状態良好。'],
            [41, 'premium',  'healthy',    false, true,  'male',    '展示個体として販売済み。'],
            [43, 'large',    'healthy',    false, true,  'female',  'ペア販売の片割れ。'],
            [44, 'standard', 'quarantine', false, false, null,      '入荷直後のため隔離中。販売はしない。'],
        ];
        foreach ($identified as [$speciesIndex, $grade, $status, $sellable, $sold, $gender, $comment]) {
            $this->insert([
                'parent_id'        => null,
                'product_id'       => $lastOfSpecies[$speciesIndex],
                'quantity'         => 1,
                'grade'            => $grade,
                'price_adjustment' => self::GRADE_ADJUSTMENT[$grade],
                'status'           => $status,
                'origin'           => 'purchased',
                'gender'           => $gender,
                'comment'          => $comment,
                'is_sold'          => $sold,
                'is_sellable'      => $sellable,
                'created_at'       => (clone $clock)->addHours($total),
            ]);
            $total++;
        }

        // ---- 分割 ----
        // 親を quantity = 0 に落とし、生存分と（売却 / 死亡 / 選別 / 繁殖用）に分けていく
        $takeSizes = [3, 5, 2, 4, 1, 6, 2, 3];
        $step = 0;

        while ($total <= self::TARGET - 2 && $queue !== []) {
            $parent = array_shift($queue);
            $take   = min($parent['quantity'] - 1, $takeSizes[$step % count($takeSizes)]);
            $remain = $parent['quantity'] - $take;
            $at     = (clone $clock)->addHours($total);

            // 親は履歴レコードになる
            DB::table('creatures')->where('id', $parent['id'])->update([
                'quantity'    => 0,
                'is_sellable' => false,
                'updated_at'  => $at,
            ]);

            // 生存側。3回に1回は次の成長段階の商品へ引き継ぐ
            $aliveProductId = ($step % 3 === 0 && isset($nextProduct[$parent['product_id']]))
                ? $nextProduct[$parent['product_id']]
                : $parent['product_id'];
            $aliveGrade = $parent['grade'];

            $aliveId = $this->insert([
                'parent_id'        => $parent['id'],
                'product_id'       => $aliveProductId,
                'quantity'         => $remain,
                'grade'            => $aliveGrade,
                'price_adjustment' => self::GRADE_ADJUSTMENT[$aliveGrade],
                'status'           => 'healthy',
                'origin'           => 'bred_in_house',
                'gender'           => null,
                'comment'          => $aliveProductId === $parent['product_id'] ? null : '成長により次の段階へ移行。',
                'is_sold'          => false,
                'is_sellable'      => true,
                'created_at'       => $at,
            ]);
            $total++;
            if ($remain >= 2) {
                $queue[] = ['id' => $aliveId, 'product_id' => $aliveProductId, 'quantity' => $remain, 'grade' => $aliveGrade];
            }

            // 分岐側
            $other = $this->branch($step, $parent, $at);
            $otherId = $this->insert($other['row'] + [
                'parent_id'  => $parent['id'],
                'product_id' => $parent['product_id'],
                'quantity'   => $take,
                'created_at' => (clone $at)->addMinutes(5),
            ]);
            $total++;
            if ($other['requeue'] && $take >= 2) {
                $queue[] = ['id' => $otherId, 'product_id' => $parent['product_id'], 'quantity' => $take, 'grade' => $other['row']['grade']];
            }

            $step++;
        }
    }

    /**
     * 分割の「生存側ではないほう」を決める。
     * 売却:6 / 選別:1 / 死亡:1 / 病気:1 / 繁殖用:1 の割合で回す。
     */
    private function branch(int $step, array $parent, Carbon $at): array
    {
        $kind = $step % 10;

        // 選別で大きい個体を分けた。販売可のまま残す
        if ($kind === 5) {
            return [
                'requeue' => true,
                'row' => [
                    'grade'            => 'large',
                    'price_adjustment' => self::GRADE_ADJUSTMENT['large'],
                    'status'           => 'healthy',
                    'origin'           => 'bred_in_house',
                    'gender'           => null,
                    'comment'          => 'サイズ選別により分割。',
                    'is_sold'          => false,
                    'is_sellable'      => true,
                    'deleted_at'       => null,
                ],
            ];
        }

        // 死亡
        if ($kind === 7) {
            return [
                'requeue' => false,
                'row' => [
                    'grade'            => $parent['grade'],
                    'price_adjustment' => 0,
                    'status'           => 'dead',
                    'origin'           => 'bred_in_house',
                    'gender'           => null,
                    'comment'          => '状態悪化により死亡。',
                    'is_sold'          => false,
                    'is_sellable'      => false,
                    // 記録として残すものと、整理して論理削除するものを混ぜる
                    'deleted_at'       => $step % 20 === 7 ? (clone $at)->addDays(14) : null,
                ],
            ];
        }

        // 病気。治療のため販売停止
        if ($kind === 8) {
            return [
                'requeue' => false,
                'row' => [
                    'grade'            => $parent['grade'],
                    'price_adjustment' => -500,
                    'status'           => 'sick',
                    'origin'           => 'bred_in_house',
                    'gender'           => null,
                    'comment'          => '治療中のため販売停止。',
                    'is_sold'          => false,
                    'is_sellable'      => false,
                    'deleted_at'       => null,
                ],
            ];
        }

        // 繁殖用に確保。販売しない
        if ($kind === 9) {
            return [
                'requeue' => false,
                'row' => [
                    'grade'            => $parent['grade'],
                    'price_adjustment' => 0,
                    'status'           => 'healthy',
                    'origin'           => 'bred_in_house',
                    'gender'           => $step % 20 === 9 ? 'female' : 'male',
                    'comment'          => '繁殖用に確保。販売はしない。',
                    'is_sold'          => false,
                    'is_sellable'      => false,
                    'deleted_at'       => null,
                ],
            ];
        }

        // 売却済み。order_items から参照される
        return [
            'requeue' => false,
            'row' => [
                'grade'            => $parent['grade'],
                'price_adjustment' => self::GRADE_ADJUSTMENT[$parent['grade']],
                'status'           => 'healthy',
                'origin'           => 'bred_in_house',
                'gender'           => $step % 2 === 0 ? 'male' : 'female',
                'comment'          => '販売により分割。',
                'is_sold'          => true,
                'is_sellable'      => false,
                'deleted_at'       => null,
            ],
        ];
    }

    /** 既定値を補ってレコードを1件挿入し、採番された id を返す */
    private function insert(array $row): int
    {
        $row += ['deleted_at' => null];
        $row['updated_at'] = $row['created_at'];

        return DB::table('creatures')->insertGetId($row);
    }
}
