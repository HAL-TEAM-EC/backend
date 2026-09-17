<?php

use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\SpeciesController;
use App\Http\Controllers\Api\TagController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| 店頭向け API
|--------------------------------------------------------------------------
|
| 管理者機能（商品の登録・在庫操作など）はここには置かない。
| 利用者は X-User-Id ヘッダで識別する（認証は別のAPIサーバーが持つ）。
| 一覧は既定で1ページ12件。?per_page= で変更できる（上限100）。
| 価格はすべて税込を正として返す。
|
*/

// ---- 検索 -------------------------------------------------------------
// 種族・商品・個体の特徴を横断する全体ワード検索
// GET /api/search?q=ベタ&type=all|species|products|creatures
Route::get('search', SearchController::class)->name('search');

// ---- カテゴリ ---------------------------------------------------------
Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('categories/{category}', [CategoryController::class, 'show'])->name('categories.show');

// ---- 種族 -------------------------------------------------------------
// ?category_id= でカテゴリ別（下位カテゴリ込み）
// ?sort=recommended|newest|price_asc|price_desc|name
Route::get('species', [SpeciesController::class, 'index'])->name('species.index');
Route::get('species/{species}', [SpeciesController::class, 'show'])->name('species.show');
Route::get('species/{species}/products', [SpeciesController::class, 'products'])->name('species.products');

// ---- 商品 -------------------------------------------------------------
Route::get('products', [ProductController::class, 'index'])->name('products.index');
Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
// grade 別の在庫合算値
Route::get('products/{product}/stock', [ProductController::class, 'stock'])->name('products.stock');
// 名指しで選べる識別個体の一覧（?all=1 で個体群も含む）
Route::get('products/{product}/creatures', [ProductController::class, 'creatures'])->name('products.creatures');

// ---- タグ -------------------------------------------------------------
Route::get('tags', [TagController::class, 'index'])->name('tags.index');
Route::get('tags/{tag}', [TagController::class, 'show'])->name('tags.show');

// ---- カート -----------------------------------------------------------
Route::prefix('cart')->name('cart.')->group(function () {
    Route::get('/', [CartController::class, 'index'])->name('index');
    Route::post('/', [CartController::class, 'store'])->name('store');
    Route::patch('{cart}', [CartController::class, 'update'])->name('update');
    Route::delete('{cart}', [CartController::class, 'destroy'])->name('destroy');
    Route::delete('/', [CartController::class, 'clear'])->name('clear');
    // 重複行の統合（保険）
    Route::post('merge', [CartController::class, 'merge'])->name('merge');
});

// ---- 購入 -------------------------------------------------------------
// 確認（在庫はロックしない）
Route::get('checkout/preview', [CheckoutController::class, 'preview'])->name('checkout.preview');
// 確定（ここで初めて在庫をロックして引き当てる）
Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');

// ---- 注文照会 ---------------------------------------------------------
Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
// ゲスト注文は ?postal_code= が必要
Route::get('orders/{orderNumber}', [OrderController::class, 'show'])->name('orders.show');
