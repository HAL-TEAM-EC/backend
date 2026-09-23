<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 30);
            // 認証は別APIサーバー側。このDBに users テーブルは存在しないため FK は張らない
            $table->unsignedBigInteger('user_id')->nullable();
            // 'credit_card' | 'bank_transfer' | 'cod'
            $table->string('payment_method', 20);
            // 'pending' | 'paid' | 'preparing' | 'shipped' | 'delivered' | 'cancelled'
            $table->string('status', 20)->default('pending');
            // 円
            $table->unsignedInteger('subtotal');
            $table->unsignedInteger('shipping_fee')->default(0);
            $table->unsignedInteger('total_price');
            // 円。base_price が税込のため内税額（内訳表示用）
            $table->unsignedInteger('tax_amount')->default(0);
            // 配送先は購入時点のスナップショット
            $table->string('shipping_name', 100);
            $table->string('shipping_name_kana', 100)->nullable();
            // ハイフン有無はアプリ側で統一すること
            $table->string('shipping_postal_code', 8);
            $table->string('shipping_prefecture', 10);
            $table->string('shipping_city', 100);
            $table->string('shipping_address_line1', 255);
            $table->string('shipping_address_line2', 255)->nullable();
            $table->string('shipping_phone', 20);
            $table->text('note')->nullable();
            // 注文確定日時は created_at に一本化している（order_date は作らない）
            $table->timestamps();

            $table->unique('order_number');
            $table->index('user_id');
            $table->index('status');

            // 論理削除なし。キャンセルは status = 'cancelled' で表現する
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
