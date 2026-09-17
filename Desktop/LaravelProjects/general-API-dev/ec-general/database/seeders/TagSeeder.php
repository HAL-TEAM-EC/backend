<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** 商品に付ける色分けタグ20件。論理削除は持たない。 */
class TagSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 1, 20, 10, 0, 0);

        $tags = [
            ['初心者向け',     'beginner',        '#4caf50'],
            ['人気',           'popular',         '#ff5722'],
            ['希少種',         'rare',            '#9c27b0'],
            ['国産',           'domestic',        '#2196f3'],
            ['外国産',         'imported',        '#03a9f4'],
            ['繁殖個体',       'captive-bred',    '#8bc34a'],
            ['セール',         'sale',            '#f44336'],
            ['新入荷',         'new-arrival',     '#ffc107'],
            ['大型',           'large-size',      '#795548'],
            ['小型',           'small-size',      '#00bcd4'],
            ['丈夫',           'hardy',           '#607d8b'],
            ['水槽映え',       'aquascape',       '#009688'],
            ['単独飼育',       'solitary',        '#673ab7'],
            ['混泳可',         'community',       '#3f51b5'],
            ['ペア',           'pair',            '#e91e63'],
            ['色揚げ',         'color-enhanced',  '#ff9800'],
            ['品評会入賞',     'award-winning',   '#ffd700'],
            ['耐陰性あり',     'shade-tolerant',  '#9e9e9e'],
            ['餌付け済み',     'feeding-trained', '#cddc39'],
            ['送料無料',       'free-shipping',   '#000000'],
        ];

        foreach ($tags as $i => [$name, $slug, $color]) {
            $at = (clone $base)->addMinutes($i);
            DB::table('tags')->insert([
                'name'       => $name,
                'color_code' => $color,
                'slug'       => $slug,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }
    }
}
