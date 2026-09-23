<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 商品とタグの中間テーブル。1商品につき2タグ、45商品分の90件を生成する。
 * PRIMARY KEY (product_id, tag_id) なので同一商品に同じタグを2度付けないこと。
 */
class ProductTagSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 2, 25, 10, 0, 0);

        $productIds = DB::table('products')->whereNull('deleted_at')->orderBy('id')->pluck('id')->all();
        $tagIds     = DB::table('tags')->orderBy('id')->pluck('id')->all();
        $tagCount   = count($tagIds);

        $seq = 0;
        // 1件おきに商品を選び、合計が100件を超えないようにする
        foreach ($productIds as $i => $productId) {
            if ($i % 2 !== 0) {
                continue;
            }

            $first  = $i % $tagCount;
            $second = ($i * 3 + 5) % $tagCount;
            if ($first === $second) {
                $second = ($second + 1) % $tagCount;
            }

            foreach ([$first, $second] as $tagIndex) {
                $at = (clone $base)->addMinutes($seq++);
                DB::table('product_tags')->insert([
                    'product_id' => $productId,
                    'tag_id'     => $tagIds[$tagIndex],
                    'created_at' => $at,
                    'updated_at' => $at,
                ]);
            }
        }
    }
}
