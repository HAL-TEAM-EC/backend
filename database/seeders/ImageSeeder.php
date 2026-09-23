<?php

namespace Database\Seeders;

use Database\Seeders\Support\Catalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * public/image の実ファイルを images テーブルに登録する。
 *
 * path には public/ からの相対パス（image/fishes/beta-01.jpg）を入れる。
 * public/ がドキュメントルートなので、この値がそのまま公開URLのパスになる。
 *
 * 【割り当ての方針】
 * 1種族につき image/<フォルダ>/<種族>-01.jpg 〜 -03 の3枚がある。
 * この3枚は「同じ種族の別個体」の写真なので、
 *
 *   識別個体を持つ種族（21種）… 3枚を3個体に1枚ずつ割り当てる（-01/-02/-03 = 別個体）
 *                                種族の画像には -01 を使い回す
 *   個体群だけの種族（19種）  … 個体を名指ししないので、3枚とも種族の画像にする
 *
 * 商品とカテゴリの画像は代表写真（-01）の使い回し。
 * 結果として public/image の120ファイルがすべてどこかで参照される。
 *
 * imageable_type には AppServiceProvider の enforceMorphMap で登録した別名
 * （categories / species / products / creatures）が入る。フルクラス名は入れない。
 */
class ImageSeeder extends Seeder
{
    private int $seq = 0;

    public function run(): void
    {
        $base = Carbon::create(2026, 3, 20, 10, 0, 0);

        $catalogue  = collect(Catalogue::species())->keyBy('name');
        $speciesIds = DB::table('species')->whereNull('deleted_at')->pluck('id', 'name');
        $speciesBy  = $speciesIds->flip(); // id => name

        // ---- 識別個体（quantity = 1 の起点レコード）に1枚ずつ ----
        $identifiedBySpecies = DB::table('creatures')
            ->join('products', 'products.id', '=', 'creatures.product_id')
            ->whereNull('creatures.parent_id')
            ->whereNull('creatures.deleted_at')
            ->where('creatures.quantity', 1)
            ->orderBy('creatures.id')
            ->get(['creatures.id as id', 'products.species_id as species_id'])
            ->groupBy('species_id');

        foreach ($identifiedBySpecies as $speciesId => $creatures) {
            $species = $catalogue[$speciesBy[$speciesId]];

            foreach ($creatures->values() as $slot => $creature) {
                // 写真1枚 = 個体1件。使い回さない
                $file = $species['files'][$slot] ?? $species['files'][0];

                $this->put(
                    $base,
                    'creatures',
                    $creature->id,
                    Catalogue::path($species['dir'], $file),
                    0,
                    true,
                    sprintf('%s 個体%d', $species['name'], $slot + 1),
                );
            }
        }

        // ---- 種族 ----
        foreach (Catalogue::species() as $species) {
            $speciesId = $speciesIds[$species['name']];

            // 識別個体を持つ種族は代表写真1枚だけ（残り2枚は個体側で使っている）。
            // 個体群だけの種族は3枚とも種族の画像にする
            $files = $species['identified']
                ? [$species['files'][0]]
                : $species['files'];

            foreach ($files as $order => $file) {
                $this->put(
                    $base,
                    'species',
                    $speciesId,
                    Catalogue::path($species['dir'], $file),
                    $order,
                    $order === 0,
                    $order === 0 ? $species['name'] : sprintf('%s（%d枚目）', $species['name'], $order + 1),
                );
            }
        }

        // ---- 商品。種族の代表写真を使い回す ----
        $products = DB::table('products')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'species_id', 'name']);

        // セット商品は種族を持たないので、各カテゴリの代表種から1枚借りる
        $setFallback = [];
        foreach (Catalogue::rootCategories() as $rootSlug => $root) {
            foreach (Catalogue::species() as $species) {
                if (Catalogue::rootOf($species['category']) === $rootSlug) {
                    $setFallback[] = Catalogue::path($species['dir'], $species['files'][0]);
                    break;
                }
            }
        }

        $setIndex = 0;
        foreach ($products as $product) {
            if ($product->species_id === null) {
                $this->put($base, 'products', $product->id,
                    $setFallback[$setIndex % count($setFallback)], 0, true, $product->name);
                $setIndex++;

                continue;
            }

            $species = $catalogue[$speciesBy[$product->species_id]];

            $this->put($base, 'products', $product->id,
                Catalogue::path($species['dir'], $species['files'][0]), 0, true, $product->name);
        }

        // ---- カテゴリ。所属する種族の代表写真を使い回す ----
        $categories = DB::table('categories')->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'slug', 'parent_id', 'name']);

        foreach ($categories as $category) {
            $species = $this->representativeSpecies($category->slug);

            if ($species === null) {
                continue;
            }

            $this->put($base, 'categories', $category->id,
                Catalogue::path($species['dir'], $species['files'][0]), 0, true, $category->name);
        }
    }

    /**
     * カテゴリの代表となる種族。
     * 下位カテゴリはそこに属する最初の種族、最上位カテゴリは配下の最初の種族。
     *
     * @return array<string, mixed>|null
     */
    private function representativeSpecies(string $categorySlug): ?array
    {
        $isRoot = array_key_exists($categorySlug, Catalogue::rootCategories());

        foreach (Catalogue::species() as $species) {
            $matches = $isRoot
                ? Catalogue::rootOf($species['category']) === $categorySlug
                : $species['category'] === $categorySlug;

            if ($matches) {
                return $species;
            }
        }

        return null;
    }

    /** 1件登録する */
    private function put(
        Carbon $base,
        string $type,
        int $id,
        string $path,
        int $sortOrder,
        bool $isPrimary,
        ?string $alt,
    ): void {
        $at = (clone $base)->addMinutes($this->seq++);

        DB::table('images')->insert([
            'imageable_type' => $type,
            'imageable_id'   => $id,
            'path'           => $path,
            'sort_order'     => $sortOrder,
            'is_primary'     => $isPrimary,
            'alt'            => $alt,
            'created_at'     => $at,
            'updated_at'     => $at,
        ]);
    }
}
