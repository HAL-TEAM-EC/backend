<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            // 販売後に分割されたレコードを指す
            $table->unsignedBigInteger('creature_id');
            // 購入時点のスナップショット
            $table->string('product_name', 255);
            // 購入時点の個体特徴スナップショット
            $table->json('attributes')->nullable();
            $table->unsignedInteger('quantity');
            // 円。base_price + price_adjustment の確定値
            $table->unsignedInteger('purchase_unit_price');
            // 円。purchase_unit_price × quantity
            $table->unsignedInteger('purchase_subtotal');
            $table->timestamps();

            $table->index('order_id');
            $table->index('creature_id');
            $table->index('product_id');

            $table->foreign('order_id')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('creature_id')->references('id')->on('creatures')->restrictOnDelete();

            // 1つのカート行が複数の creature にまたがる場合、行が分割される。
            // 同一 order_id で同一 product_id の行が並ぶのは正常な状態
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
