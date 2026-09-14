<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 「この種のこの成長段階をいくらで売るか」を表す商品を生成する。
 * 1種族あたり2つの成長段階＝90件、セット商品4件、論理削除済み2件の計96件。
 * base_price は税込。UNIQUE(species_id, growth_stage_name, deleted_at) に抵触しないよう
 * 同一種族内で成長段階名が重複しないように組み立てている。
 */
class ProductSeeder extends Seeder
{
    /** 上位カテゴリ(L1)ごとの成長段階 [名称, 並び順, 税込基準価格] */
    private const STAGES = [
        'fish'       => [['卵', 1, 300], ['稚魚', 2, 600], ['若魚', 3, 1200], ['成魚', 4, 2500]],
        'insect'     => [['卵', 1, 400], ['幼虫', 2, 900], ['蛹', 3, 1500], ['成虫', 4, 3800]],
        'amphibian'  => [['卵', 1, 500], ['幼生', 2, 900], ['幼体', 3, 2200], ['成体', 4, 4800]],
        'crustacean' => [['幼体', 1, 300], ['若個体', 2, 600], ['成体', 3, 1200]],
        'reptile'    => [['卵', 1, 8000], ['ベビー', 2, 15000], ['ヤング', 3, 22000], ['アダルト', 4, 32000]],
        'mollusk'    => [['稚貝', 1, 150], ['成貝', 2, 300]],
    ];

    public function run(): void
    {
        $base = Carbon::create(2026, 2, 1, 10, 0, 0);

        $categories = DB::table('categories')->get(['id', 'parent_id', 'slug'])->keyBy('id');
        $species    = DB::table('species')->orderBy('id')->get(['id', 'name', 'category_id']);

        $seq = 0;
        foreach ($species as $i => $sp) {
            $group  = $this->rootSlug($categories, $sp->category_id);
            $stages = self::STAGES[$group];
            $count  = count($stages);

            // 同一種族内で必ず異なる2段階を選ぶ
            $pick = $count >= 4
                ? ($i % 2 === 0 ? [0, 3] : [1, 3])
                : ($i % 2 === 0 ? [0, $count - 1] : [max(0, $count - 2), $count - 1]);
            $pick = array_values(array_unique($pick));

            foreach ($pick as $index) {
                [$stageName, $stageOrder, $stagePrice] = $stages[$index];
                $price = (int) (round($stagePrice * (1 + ($i % 5) * 0.15) / 10) * 10);
                $at    = (clone $base)->addHours($seq++);

                DB::table('products')->insert([
                    'species_id'         => $sp->id,
                    'growth_stage_name'  => $stageName,
                    'growth_stage_order' => $stageOrder,
                    'name'               => $sp->name . '　' . $stageName,
                    'description'        => $sp->name . 'の' . $stageName . 'です。状態を確認のうえ発送します。',
                    'admin_note'         => $i % 3 === 0 ? '仕入れ先：' . ($i % 2 === 0 ? '国内ブリーダーA' : '国内ブリーダーB') : null,
                    'base_price'         => $price,
                    'moq_number'         => $this->moq($price),
                    'deleted_at'         => null,
                    'created_at'         => $at,
                    'updated_at'         => $at,
                ]);
            }
        }

        // ---- セット商品（species_id は NULL）----
        $sets = [
            ['ビギナー水槽スターターセット', '水槽・フィルター込みで届いたその日から飼える入門セット。', 9800],
            ['メダカ繁殖ペアセット', 'オス・メスのペアと産卵床をまとめたセット。', 4800],
            ['クワガタ飼育フルセット', '成虫ペアとマット・産卵木をまとめたセット。', 7800],
            ['ツノガエル飼育スターターセット', '幼体とケース・床材・餌の一式。', 12800],
        ];
        foreach ($sets as $i => [$name, $desc, $price]) {
            $at = (clone $base)->addDays(10)->addHours($i);
            DB::table('products')->insert([
                'species_id'         => null,
                'growth_stage_name'  => 'セット',
                'growth_stage_order' => 1,
                'name'               => $name,
                'description'        => $desc,
                'admin_note'         => '構成内容は set_sales で管理',
                'base_price'         => $price,
                'moq_number'         => 1,
                'deleted_at'         => null,
                'created_at'         => $at,
                'updated_at'         => $at,
            ]);
        }

        // ---- 論理削除済み商品（取扱終了）----
        foreach ([0, 1] as $i) {
            $sp = $species[$i];
            $at = (clone $base)->addDays(20)->addHours($i);
            DB::table('products')->insert([
                'species_id'         => $sp->id,
                'growth_stage_name'  => '若魚',
                'growth_stage_order' => 3,
                'name'               => $sp->name . '　若魚（取扱終了）',
                'description'        => '取扱を終了した商品です。',
                'admin_note'         => '取扱終了',
                'base_price'         => 1800,
                'moq_number'         => 1,
                'deleted_at'         => (clone $at)->addDays(60),
                'created_at'         => $at,
                'updated_at'         => (clone $at)->addDays(60),
            ]);
        }
    }

    /** カテゴリの親をたどって L1 の slug を返す */
    private function rootSlug($categories, int $categoryId): string
    {
        $current = $categories[$categoryId];
        while ($current->parent_id !== null) {
            $current = $categories[$current->parent_id];
        }

        return $current->slug;
    }

    /** 単価が安い商品ほど最小注文数を大きくする */
    private function moq(int $price): int
    {
        return match (true) {
            $price < 500  => 20,
            $price < 1000 => 10,
            $price < 2000 => 5,
            default       => 1,
        };
    }
}
