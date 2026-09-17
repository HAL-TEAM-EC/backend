<?php

namespace Database\Seeders;

use Database\Seeders\Support\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * カテゴリ17件（最上位4件＋下位13件）。
 *
 * 最上位は 魚 / 植物 / 爬虫類 / 昆虫 の4種で、画像フォルダの構成と一対一で対応する。
 * 階層構造のテーブルなので子（13件）を親（4件）より多くしてある。
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 1, 10, 10, 0, 0);
        $seq  = 0;

        foreach (Catalogue::rootCategories() as $slug => $root) {
            $at = (clone $base)->addMinutes($seq);

            $parentId = DB::table('categories')->insertGetId([
                'parent_id'     => null,
                'name'          => $root['name'],
                'description'   => $root['description'],
                'slug'          => $slug,
                'sort_order'    => $seq + 1,
                'major_species' => json_encode($root['major'], JSON_UNESCAPED_UNICODE),
                'deleted_at'    => null,
                'created_at'    => $at,
                'updated_at'    => $at,
            ]);
            $seq++;

            // 下位カテゴリ
            $childOrder = 0;
            foreach (Catalogue::subCategories() as $childSlug => $child) {
                if ($child['parent'] !== $slug) {
                    continue;
                }

                $childAt = (clone $base)->addMinutes($seq);

                DB::table('categories')->insert([
                    'parent_id'     => $parentId,
                    'name'          => $child['name'],
                    'description'   => $child['description'],
                    'slug'          => $childSlug,
                    'sort_order'    => ++$childOrder,
                    'major_species' => json_encode(
                        $this->majorSpeciesOf($childSlug),
                        JSON_UNESCAPED_UNICODE,
                    ),
                    'deleted_at'    => null,
                    'created_at'    => $childAt,
                    'updated_at'    => $childAt,
                ]);
                $seq++;
            }
        }
    }

    /**
     * 下位カテゴリの代表種。所属する種族名から先頭3件を拾う。
     *
     * @return list<string>
     */
    private function majorSpeciesOf(string $categorySlug): array
    {
        $names = [];

        foreach (Catalogue::species() as $species) {
            if ($species['category'] === $categorySlug) {
                $names[] = $species['name'];
            }
        }

        return array_slice($names, 0, 3);
    }
}
