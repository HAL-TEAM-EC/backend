<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * カートを30件生成する。
 *
 * - quantity >= 2 の個体群から「何匹買う」ケース → creature_id は NULL。
 *   注文確定時に (product_id, grade) から優先順位で解決する。
 * - quantity = 1 の識別個体を名指しで選んだケース → creature_id を格納。
 *
 * grade はどちらのケースでも必ず入れる。creature_id が入っていても、
 * その個体が売れてしまったときの代替候補探索に使うため。
 */
class CartSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 5, 10, 13, 0, 0);

        // 在庫として販売可能な (product_id, grade) の組み合わせ
        $stock = DB::table('creatures')
            ->where('is_sellable', true)
            ->whereNull('deleted_at')
            ->groupBy('product_id', 'grade')
            ->orderBy('product_id')
            ->get(['product_id', 'grade'])
            ->all();

        // 名指しで選べる識別個体（quantity = 1 かつ販売可）
        $identified = DB::table('creatures')
            ->where('is_sellable', true)
            ->where('is_sold', false)
            ->where('quantity', 1)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'product_id', 'grade'])
            ->all();

        $rows = [];

        // 識別個体を名指しで入れたカート。全30件のうち最大8件まで
        foreach ($identified as $i => $creature) {
            if ($i >= 8) {
                break;
            }
            $rows[] = [
                'product_id'  => $creature->product_id,
                'grade'       => $creature->grade,
                'creature_id' => $creature->id,
                'quantity'    => 1,
            ];
        }

        // 個体群から数量だけ指定したカート。30件になるまで埋める
        $stockCount = count($stock);
        for ($i = 0; count($rows) < 30; $i++) {
            $entry = $stock[$i % $stockCount];
            $rows[] = [
                'product_id'  => $entry->product_id,
                'grade'       => $entry->grade,
                'creature_id' => null,
                'quantity'    => [1, 2, 3, 5, 10][$i % 5],
            ];
        }

        foreach ($rows as $i => $row) {
            $at = (clone $base)->addHours($i * 3);
            DB::table('carts')->insert($row + [
                // 先頭3件は未ログインのゲストカート
                'user_id'    => $i < 3 ? null : 100 + ($i % 12),
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }
}
