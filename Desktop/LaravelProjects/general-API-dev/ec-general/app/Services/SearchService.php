<?php

namespace App\Services;

use App\Models\Creature;
use App\Models\Product;
use App\Models\Species;
use Illuminate\Database\Eloquent\Builder;

/**
 * 全体ワード検索。種族・商品・個体の特徴を横断する。
 *
 * キーワードは空白（半角・全角）で区切り、すべての語を含むものを返す（AND）。
 * 1語のなかでは対象カラムをまたいで OR で照合する。
 *
 * 個体は「特徴で探す」ための検索なので comment / grade / gender を見るほか、
 * 「ベタ」のような種族名でも引けるように商品・種族名からも辿れるようにしてある。
 * 店頭向けなので販売可能な個体だけを対象にする。
 */
class SearchService
{
    /** 1語あたりの最小文字数。これ未満の語は無視する */
    private const MIN_TERM_LENGTH = 1;

    /**
     * キーワードを語に分解する。
     *
     * @return list<string>
     */
    public function terms(string $keyword): array
    {
        $parts = preg_split('/[\s\x{3000}]+/u', trim($keyword)) ?: [];

        return array_values(array_filter(
            $parts,
            static fn (string $term) => mb_strlen($term) >= self::MIN_TERM_LENGTH,
        ));
    }

    /** 種族を検索する */
    public function species(string $keyword): Builder
    {
        $query = Species::query();

        foreach ($this->terms($keyword) as $term) {
            $query->where(function (Builder $q) use ($term) {
                $like = $this->like($term);
                $q->where('name', 'like', $like)
                    ->orWhere('short_comment', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('long_comment', 'like', $like)
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', $like));
            });
        }

        return $query;
    }

    /** 商品を検索する。種族名でも引けるようにする */
    public function products(string $keyword): Builder
    {
        $query = Product::query();

        foreach ($this->terms($keyword) as $term) {
            $query->where(function (Builder $q) use ($term) {
                $like = $this->like($term);
                $q->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('growth_stage_name', 'like', $like)
                    ->orWhereHas('species', fn (Builder $s) => $s->where('name', 'like', $like))
                    ->orWhereHas('tags', fn (Builder $t) => $t->where('name', 'like', $like));
            });
        }

        return $query;
    }

    /**
     * 個体の特徴を検索する。
     * 販売できない個体（死亡・売却済み・繁殖用・履歴レコード）は対象外。
     */
    public function creatures(string $keyword): Builder
    {
        $query = Creature::query()->sellable()->inStock();

        foreach ($this->terms($keyword) as $term) {
            $query->where(function (Builder $q) use ($term) {
                $like = $this->like($term);
                $q->where('comment', 'like', $like)
                    ->orWhere('grade', 'like', $like)
                    ->orWhere('gender', 'like', $like)
                    ->orWhereHas('product', fn (Builder $p) => $p
                        ->where('name', 'like', $like)
                        ->orWhereHas('species', fn (Builder $s) => $s->where('name', 'like', $like)));
            });
        }

        return $query;
    }

    /** LIKE のワイルドカードをエスケープしてから部分一致にする */
    private function like(string $term): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';
    }
}
