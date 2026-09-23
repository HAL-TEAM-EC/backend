<?php

namespace App\Services;

use App\Exceptions\DuplicateProductException;
use App\Models\Product;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * 商品の登録・復元。
 *
 * UNIQUE (species_id, growth_stage_name, deleted_at) を張ってあるため、
 * 論理削除済みの商品を restore() すると、同じ種族・同じ成長段階の生存レコードが
 * ある場合に一意制約違反で例外が飛ぶ。Laravel はここで生の QueryException を
 * 投げるので、放置すると利用者に 500 が返る。必ず事前確認と変換を挟む。
 */
class ProductService
{
    /**
     * 論理削除された商品を復元する。
     *
     * 事前チェックと UNIQUE 制約の二段構えにしてある。事前チェックだけだと
     * 確認と復元の間に他のリクエストが同じ組み合わせを作る余地が残るため、
     * 最終的な保証は DB の制約に任せ、その例外を業務例外に変換する。
     */
    public function restore(Product $product): Product
    {
        return DB::transaction(function () use ($product) {
            if ($this->liveDuplicateExists($product)) {
                throw new DuplicateProductException(sprintf(
                    '同じ種族・成長段階の商品が既に存在するため復元できません。（%s / %s）先に既存の商品を確認してください。',
                    $product->species?->name ?? 'セット商品',
                    $product->growth_stage_name,
                ));
            }

            try {
                $product->restore();
            } catch (QueryException $e) {
                // 事前チェックをすり抜けた同時実行。生の例外は外に出さない
                throw new DuplicateProductException(
                    '同じ種族・成長段階の商品が同時に登録されたため復元できませんでした。時間を置いて再度お試しください。',
                    previous: $e,
                );
            }

            return $product;
        });
    }

    /**
     * 論理削除する。
     *
     * UNIQUE (species_id, growth_stage_name, deleted_at) は deleted_at も
     * キーに含んでいるため、同じ種族・成長段階の商品を「同一秒」に2件削除すると
     * 一意制約違反になる。MySQL の timestamp が既定で秒精度しか持たないためで、
     *   商品を削除 → 同じ種族・段階の後継商品を登録 → それも同じ秒に削除
     * という流れで実際に踏む。生の QueryException が出ると 500 になるので変換する。
     *
     * マイグレーション側で softDeletes(precision: 6) にすればマイクロ秒精度になり、
     * 現実的には衝突しなくなる。根本対処はそちらを推奨。
     */
    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product) {
            try {
                $product->delete();
            } catch (QueryException $e) {
                throw new DuplicateProductException(
                    '同じ種族・成長段階の商品が同時に削除されたため処理できませんでした。少し時間を置いて再度お試しください。',
                    previous: $e,
                );
            }
        });
    }

    /**
     * 復元先に衝突する生存レコードがあるか。
     *
     * セット商品（species_id が NULL）は MySQL の仕様上 UNIQUE が効かないので
     * DB では弾けない。名前で重複を見てアプリ側で防ぐ。
     */
    private function liveDuplicateExists(Product $product): bool
    {
        $query = Product::query();

        // 未保存のモデル（新規登録時）は除外すべき id を持たない
        if ($product->exists) {
            $query->whereKeyNot($product->getKey());
        }

        if ($product->species_id === null) {
            return $query->whereNull('species_id')
                ->where('name', $product->name)
                ->exists();
        }

        return $query->where('species_id', $product->species_id)
            ->where('growth_stage_name', $product->growth_stage_name)
            ->exists();
    }

    /**
     * 新規登録。セット商品の重複は DB で弾けないのでここで確認する。
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Product
    {
        return DB::transaction(function () use ($attributes) {
            $product = new Product($attributes);

            if ($this->liveDuplicateExists($product)) {
                throw new DuplicateProductException('同じ種族・成長段階の商品が既に存在します。');
            }

            try {
                $product->save();
            } catch (QueryException $e) {
                throw new DuplicateProductException('同じ種族・成長段階の商品が既に存在します。', previous: $e);
            }

            return $product;
        });
    }
}
