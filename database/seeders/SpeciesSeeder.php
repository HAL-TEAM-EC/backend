<?php

namespace Database\Seeders;

use Database\Seeders\Support\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 種族40件。4カテゴリ × 10種で、画像フォルダの構成と一致させてある。
 *
 * recommends はおすすめ度1〜5。ユーザーには表示せず、おすすめ順の並び替えに使う。
 */
class SpeciesSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 1, 15, 10, 0, 0);

        $categoryIds = DB::table('categories')->whereNull('deleted_at')->pluck('id', 'slug');

        foreach (Catalogue::species() as $index => $species) {
            $at = (clone $base)->addMinutes($index);

            DB::table('species')->insert([
                'name'          => $species['name'],
                'category_id'   => $categoryIds[$species['category']],
                'short_comment' => $species['short'],
                'description'   => $species['description'],
                'recommends'    => $species['recommends'],
                'long_comment'  => $species['long'],
                'deleted_at'    => null,
                'created_at'    => $at,
                'updated_at'    => $at,
            ]);
        }
    }
}
