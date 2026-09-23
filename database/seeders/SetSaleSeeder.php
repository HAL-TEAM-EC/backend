<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * セット商品の構成を定義する。1セットあたり3構成要素の計12件。
 * product_id（セット親）は species_id が NULL の商品、set_product_id は通常商品なので
 * 「自分自身をセットに含める」循環は構造上発生しない。
 */
class SetSaleSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 2, 20, 10, 0, 0);

        $setProducts = DB::table('products')
            ->whereNull('species_id')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $components = DB::table('products')
            ->whereNotNull('species_id')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $seq = 0;
        foreach ($setProducts as $n => $setProductId) {
            // セットごとに異なる3商品を構成要素にする
            for ($k = 0; $k < 3; $k++) {
                $componentId = $components[($n * 7 + $k * 3) % count($components)];
                $at = (clone $base)->addHours($seq++);

                DB::table('set_sales')->insert([
                    'product_id'     => $setProductId,
                    'set_product_id' => $componentId,
                    'quantity'       => [1, 2, 5][$k],
                    'deleted_at'     => null,
                    'created_at'     => $at,
                    'updated_at'     => $at,
                ]);
            }
        }
    }
}
