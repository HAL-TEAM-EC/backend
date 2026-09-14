<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ポリモーフィックな画像パスを90件生成する。
 * imageable_type にはモデルクラス名を入れる（Laravel の morphTo 既定の持ち方に合わせる）。
 * 同一 imageable のなかで is_primary が true になるのは1件だけ。
 */
class ImageSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 3, 20, 10, 0, 0);

        // カテゴリ（最下層のもの）12件 × 1枚
        $categoryIds = DB::table('categories')
            ->whereNull('deleted_at')
            ->whereNotNull('parent_id')
            ->orderByDesc('id')
            ->limit(12)
            ->pluck('id');
        foreach ($categoryIds as $id) {
            $this->put($base, 'App\Models\Category', $id, 'categories', 1);
        }

        // 種族 25件 × 1枚
        $speciesIds = DB::table('species')->whereNull('deleted_at')->orderBy('id')->limit(25)->pluck('id');
        foreach ($speciesIds as $id) {
            $this->put($base, 'App\Models\Species', $id, 'species', 1);
        }

        // 商品 30件。先頭10件はサブ画像付きで2枚
        $productIds = DB::table('products')->whereNull('deleted_at')->orderBy('id')->limit(30)->pluck('id')->all();
        foreach ($productIds as $i => $id) {
            $this->put($base, 'App\Models\Product', $id, 'products', $i < 10 ? 2 : 1);
        }

        // 個体 13件 × 1枚。識別できる個体の実物写真という想定
        $creatureIds = DB::table('creatures')
            ->whereNull('deleted_at')
            ->where('quantity', '<=', 2)
            ->orderBy('id')
            ->limit(13)
            ->pluck('id');
        foreach ($creatureIds as $id) {
            $this->put($base, 'App\Models\Creature', $id, 'creatures', 1);
        }
    }

    private int $seq = 0;

    /** 1つの対象に $count 枚の画像を登録する。1枚目だけ is_primary = true */
    private function put(Carbon $base, string $type, int $id, string $dir, int $count): void
    {
        for ($n = 0; $n < $count; $n++) {
            $at = (clone $base)->addMinutes($this->seq++);
            DB::table('images')->insert([
                'imageable_type' => $type,
                'imageable_id'   => $id,
                'path'           => sprintf('ec/%s/%d/%02d.jpg', $dir, $id, $n + 1),
                'sort_order'     => $n,
                'is_primary'     => $n === 0,
                'alt'            => $n === 0 ? null : 'サブカット' . $n,
                'created_at'     => $at,
                'updated_at'     => $at,
            ]);
        }
    }
}
