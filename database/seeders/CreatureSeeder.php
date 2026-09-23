<?php

namespace Database\Seeders;

use App\Constants\CreatureGender;
use App\Constants\CreatureGrade;
use App\Constants\CreatureOrigin;
use App\Constants\CreatureStatus;
use Database\Seeders\Support\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 個体99件。UTXO モデルに沿って台帳のように積み上げる。
 *
 * 【識別個体（63件）】
 * カタログで identified = true の21種族について、3枚の写真それぞれに対応する
 * 個体を1件ずつ作る（21種 × 3個体）。quantity = 1 なので名指しで購入でき、
 * ImageSeeder がこの個体に -01 / -02 / -03 の写真を1枚ずつ紐づける。
 * 最終成長段階（成魚・成株・アダルト・成虫）の商品に属する。
 *
 * 【個体群（36件）】
 * 残りの種族のうち12種について、育成段階の商品に仕入ロットを作り、
 * それぞれ1回ずつ分割する。分割した親は quantity = 0 / is_sellable = false に
 * 落とすので、親子の quantity 総量は常に一定に保たれる。
 *
 * is_sellable = true にしてよいのは quantity >= 1・status = healthy・未売却のものだけ。
 * この整合は本来 StockService が担保するが、シーダーは直接 INSERT するため
 * ここで条件を守って組み立てている。
 */
class CreatureSeeder extends Seeder
{
    public function run(): void
    {
        $clock = Carbon::create(2026, 3, 1, 9, 0, 0);
        $tick  = 0;

        $products = DB::table('products')
            ->whereNotNull('species_id')
            ->whereNull('deleted_at')
            ->orderBy('species_id')
            ->orderBy('growth_stage_order')
            ->get(['id', 'species_id', 'base_price', 'growth_stage_order']);

        $speciesIds  = DB::table('species')->whereNull('deleted_at')->pluck('id', 'name');
        $bySpecies   = $products->groupBy('species_id');

        // ---- 識別個体（21種族 × 3個体） ----
        $identifiedIndex = 0;
        foreach (Catalogue::species() as $species) {
            if (! $species['identified']) {
                continue;
            }

            $rows    = $bySpecies[$speciesIds[$species['name']]]->values();
            $product = $rows[$rows->count() - 1]; // 最終成長段階

            foreach ($this->identifiedVariants($species, $identifiedIndex) as $variant) {
                $at = (clone $clock)->addHours($tick++);

                DB::table('creatures')->insert([
                    'parent_id'        => null,
                    'product_id'       => $product->id,
                    'quantity'         => 1,
                    'grade'            => $variant['grade'],
                    'price_adjustment' => $variant['price_adjustment'],
                    'status'           => $variant['status'],
                    'origin'           => $variant['origin'],
                    'gender'           => $variant['gender'],
                    'comment'          => $variant['comment'],
                    'is_sold'          => $variant['is_sold'],
                    'is_sellable'      => $variant['is_sellable'],
                    'deleted_at'       => null,
                    'created_at'       => $at,
                    'updated_at'       => $at,
                ]);
            }

            $identifiedIndex++;
        }

        // ---- 個体群（12ロット＋分割24件） ----
        $lotQuantities = [80, 45, 30, 60, 24, 50, 36, 20, 40, 28, 55, 32];
        $takeSizes     = [3, 5, 2, 4, 1, 6, 2, 3, 4, 2, 5, 3];

        $groupSpecies = array_values(array_filter(
            Catalogue::species(),
            static fn (array $s) => ! $s['identified'],
        ));

        foreach ($lotQuantities as $n => $quantity) {
            $species = $groupSpecies[$n];
            $rows    = $bySpecies[$speciesIds[$species['name']]]->values();
            $product = $rows[0]; // 育成段階

            $lotAt = (clone $clock)->addHours($tick++);

            $lotId = DB::table('creatures')->insertGetId([
                'parent_id'        => null,
                'product_id'       => $product->id,
                'quantity'         => $quantity,
                'grade'            => CreatureGrade::STANDARD,
                'price_adjustment' => 0,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => $n % 3 === 2 ? CreatureOrigin::BRED_IN_HOUSE : CreatureOrigin::PURCHASED,
                'gender'           => null,
                'comment'          => '入荷ロット。個体識別は行わない。',
                'is_sold'          => false,
                // 分割するので、このあと 0 / false に落とす
                'is_sellable'      => true,
                'deleted_at'       => null,
                'created_at'       => $lotAt,
                'updated_at'       => $lotAt,
            ]);

            // ---- 分割 ----
            $take      = min($quantity - 1, $takeSizes[$n]);
            $remaining = $quantity - $take;
            $splitAt   = (clone $clock)->addHours($tick++);

            // 生存分。販売可能な在庫はこちら
            DB::table('creatures')->insert([
                'parent_id'        => $lotId,
                'product_id'       => $product->id,
                'quantity'         => $remaining,
                'grade'            => CreatureGrade::STANDARD,
                'price_adjustment' => 0,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => CreatureOrigin::BRED_IN_HOUSE,
                'gender'           => null,
                'comment'          => null,
                'is_sold'          => false,
                'is_sellable'      => true,
                'deleted_at'       => null,
                'created_at'       => $splitAt,
                'updated_at'       => $splitAt,
            ]);

            // 分岐側。売却 / 死亡 / 繁殖用のいずれか
            $branch = $this->branch($n, $splitAt);
            DB::table('creatures')->insert($branch + [
                'parent_id'  => $lotId,
                'product_id' => $product->id,
                'quantity'   => $take,
                'created_at' => (clone $splitAt)->addMinutes(5),
                'updated_at' => (clone $splitAt)->addMinutes(5),
            ]);

            // 親は quantity = 0 の履歴レコードになる
            DB::table('creatures')->where('id', $lotId)->update([
                'quantity'    => 0,
                'is_sellable' => false,
                'updated_at'  => $splitAt,
            ]);
        }
    }

    /**
     * 識別個体3件分の内容。3枚の写真に対応する。
     *
     * @param  array<string, mixed>  $species
     * @return list<array<string, mixed>>
     */
    private function identifiedVariants(array $species, int $index): array
    {
        $price = $species['price'];

        // 価格調整は符号付き。特選は加算、訳ありは減算が入る
        $premium = (int) (round($price * 0.2 / 100) * 100);
        $large   = (int) (round($price * 0.08 / 100) * 100);

        $variants = [
            [
                'grade'            => CreatureGrade::PREMIUM,
                'price_adjustment' => $premium,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => CreatureOrigin::PURCHASED,
                'gender'           => CreatureGender::MALE,
                'comment'          => '特選個体。発色・体型ともに良好。',
                'is_sold'          => false,
                'is_sellable'      => true,
            ],
            [
                'grade'            => CreatureGrade::LARGE,
                'price_adjustment' => $large,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => CreatureOrigin::BRED_IN_HOUSE,
                'gender'           => CreatureGender::FEMALE,
                'comment'          => '同ロットのなかでは大きい個体。',
                'is_sold'          => false,
                'is_sellable'      => true,
            ],
            [
                'grade'            => CreatureGrade::STANDARD,
                'price_adjustment' => 0,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => CreatureOrigin::PURCHASED,
                'gender'           => CreatureGender::UNKNOWN,
                'comment'          => '状態良好。標準的な個体。',
                'is_sold'          => false,
                'is_sellable'      => true,
            ],
        ];

        // 3種族に1つは売却済みにして、注文明細から参照できるようにする
        if ($index % 3 === 0) {
            $variants[2]['is_sold']     = true;
            $variants[2]['is_sellable'] = false;
            $variants[2]['gender']      = CreatureGender::MALE;
            $variants[2]['comment']     = '販売済み。';
        }

        // 隔離中・治療中の個体も混ぜて、status を一通り出現させる
        if ($index === 5) {
            $variants[1]['status']      = CreatureStatus::QUARANTINE;
            $variants[1]['is_sellable'] = false;
            $variants[1]['comment']     = '入荷直後のため隔離中。販売はしない。';
        }

        if ($index === 11) {
            $variants[1]['status']           = CreatureStatus::SICK;
            $variants[1]['is_sellable']      = false;
            $variants[1]['price_adjustment'] = -500;
            $variants[1]['comment']          = '治療中のため販売停止。';
        }

        return $variants;
    }

    /**
     * 分割の「生存側ではないほう」。売却:8 / 死亡:2 / 繁殖用:2 の割合で回す。
     *
     * @return array<string, mixed>
     */
    private function branch(int $index, Carbon $at): array
    {
        $kind = $index % 6;

        if ($kind === 4) {
            return [
                'grade'            => CreatureGrade::STANDARD,
                'price_adjustment' => 0,
                'status'           => CreatureStatus::DEAD,
                'origin'           => CreatureOrigin::BRED_IN_HOUSE,
                'gender'           => null,
                'comment'          => '状態悪化により死亡。',
                'is_sold'          => false,
                'is_sellable'      => false,
                // 記録として残すものと、整理して論理削除するものを混ぜる
                'deleted_at'       => $index > 6 ? (clone $at)->addDays(14) : null,
            ];
        }

        if ($kind === 5) {
            return [
                'grade'            => CreatureGrade::STANDARD,
                'price_adjustment' => 0,
                'status'           => CreatureStatus::HEALTHY,
                'origin'           => CreatureOrigin::BRED_IN_HOUSE,
                'gender'           => CreatureGender::FEMALE,
                'comment'          => '繁殖用に確保。販売はしない。',
                'is_sold'          => false,
                'is_sellable'      => false,
                'deleted_at'       => null,
            ];
        }

        return [
            'grade'            => CreatureGrade::STANDARD,
            'price_adjustment' => 0,
            'status'           => CreatureStatus::HEALTHY,
            'origin'           => CreatureOrigin::BRED_IN_HOUSE,
            'gender'           => $index % 2 === 0 ? CreatureGender::MALE : CreatureGender::FEMALE,
            'comment'          => '販売により分割。',
            'is_sold'          => true,
            'is_sellable'      => false,
            'deleted_at'       => null,
        ];
    }
}
