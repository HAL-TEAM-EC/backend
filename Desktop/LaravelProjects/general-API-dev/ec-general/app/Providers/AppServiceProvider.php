<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Creature;
use App\Models\Product;
use App\Models\Species;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->enforceMorphMap();
    }

    /**
     * images.imageable_type に入る値を、フルクラス名ではなくテーブル名の別名に固定する。
     *
     * Laravel は既定で 'App\Models\Product' のようなフルクラス名を入れてしまい、
     * ER図の注記（type はテーブル名を保管）と食い違う。さらに後からクラスを
     * 別の名前空間へ移した瞬間に、既存レコードが全部参照先を見失う。
     *
     * morphMap ではなく enforceMorphMap を使う。未登録のモデルを
     * ポリモーフィックに使おうとした時点で例外を投げてくれるので、登録漏れが即座に分かる。
     *
     * 画像を持たせるモデルを増やすときは、ここに1行足すのを忘れないこと。
     */
    private function enforceMorphMap(): void
    {
        Relation::enforceMorphMap([
            'categories' => Category::class,
            'products'  => Product::class,
            'creatures' => Creature::class,
            'species'   => Species::class,
        ]);
    }
}
