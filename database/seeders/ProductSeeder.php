<?php

namespace Database\Seeders;

use Database\Seeders\Support\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 商品84件。
 *
 * 1種族につき「育成段階」と「最終段階」の2商品を作る。
 * 最終段階（成魚・成株・アダルト・成虫）の価格をカタログの price とし、
 * 育成段階はその何割か、という組み立てにしてある。base_price は税込。
 *
 * ほかにセット商品4件。セット商品は species_id を持たない。
 * UNIQUE (species_id, growth_stage_name, deleted_at) があるため、
 * 同一種族内で成長段階名が重複しないようにしている。
 */
class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 2, 1, 10, 0, 0);

        $speciesIds = DB::table('species')->whereNull('deleted_at')->pluck('id', 'name');
        $stages     = Catalogue::growthStages();

        $seq = 0;
        foreach (Catalogue::species() as $index => $species) {
            $group      = Catalogue::rootOf($species['category']);
            $groupStages = $stages[$group];

            // 育成段階は種族ごとに変えて、卵ばかりにならないようにする
            $youngIndex = $index % 2 === 0 ? 1 : 2;
            $picked     = [$groupStages[$youngIndex], $groupStages[count($groupStages) - 1]];

            foreach ($picked as $stage) {
                [$stageName, $stageOrder, $ratio] = $stage;

                // 100円未満は切り上げて見栄えの良い価格にする
                $price = (int) (ceil($species['price'] * $ratio / 100 / 10) * 10);
                $at    = (clone $base)->addHours($seq++);

                DB::table('products')->insert([
                    'species_id'         => $speciesIds[$species['name']],
                    'growth_stage_name'  => $stageName,
                    'growth_stage_order' => $stageOrder,
                    'name'               => $species['name'] . '　' . $stageName,
                    'description'        => $species['name'] . 'の' . $stageName . 'です。'
                        . '状態を確認のうえ発送します。' . $species['short'],
                    'admin_note'         => $index % 3 === 0
                        ? '仕入れ先：' . ($index % 2 === 0 ? '国内ブリーダーA' : '海外輸入B')
                        : null,
                    'base_price'         => $price,
                    'moq_number'         => $this->moq($price, $stageOrder),
                    'deleted_at'         => null,
                    'created_at'         => $at,
                    'updated_at'         => $at,
                ]);
            }
        }

        // ---- セット商品（species_id は NULL）----
        $sets = [
            ['ビギナー水槽スターターセット', '水槽・フィルター・魚を一式にした、届いたその日から飼える入門セット。', 19800],
            ['アクアテラリウム植物セット', '着生植物と観葉植物を組み合わせた、テラリウム向けの詰め合わせ。', 12800],
            ['爬虫類飼育スターターセット', 'ケージ・保温器具・紫外線ライトと生体の一式。', 39800],
            ['カブトムシ飼育フルセット', '成虫ペアとマット・産卵木・飼育ケースをまとめたセット。', 7800],
        ];

        foreach ($sets as $i => [$name, $description, $price]) {
            $at = (clone $base)->addDays(10)->addHours($i);

            DB::table('products')->insert([
                'species_id'         => null,
                'growth_stage_name'  => 'セット',
                'growth_stage_order' => 1,
                'name'               => $name,
                'description'        => $description,
                'admin_note'         => '構成内容は set_sales で管理',
                'base_price'         => $price,
                'moq_number'         => 1,
                'deleted_at'         => null,
                'created_at'         => $at,
                'updated_at'         => $at,
            ]);
        }
    }

    /**
     * 最小注文数。
     * 卵や幼生のような安価で数をまとめて売るものほど大きくする。
     */
    private function moq(int $price, int $stageOrder): int
    {
        if ($stageOrder >= 3) {
            return 1;
        }

        return match (true) {
            $price < 500  => 10,
            $price < 2000 => 5,
            $price < 5000 => 2,
            default       => 1,
        };
    }
}
