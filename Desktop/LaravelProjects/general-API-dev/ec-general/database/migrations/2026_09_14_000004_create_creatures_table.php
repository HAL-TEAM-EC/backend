<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creatures', function (Blueprint $table) {
            $table->id();
            // 自己参照。分割元。NULL は仕入・繁殖の起点
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('product_id');
            // 0 も有効値（分割済みの履歴レコード）
            $table->unsignedInteger('quantity');
            // carts.grade と突き合わせて creature を解決するため NULL 不可。
            // SQL では NULL = NULL が真にならず、NULL だと永久にマッチしない
            $table->string('grade', 30)->default('standard');
            // 値引き（負値）が入るため符号付き
            $table->integer('price_adjustment')->default(0);
            // 'healthy' | 'sick' | 'dead' | 'quarantine'
            $table->string('status', 20)->default('healthy');
            // 'purchased' | 'bred_in_house' | 'other'
            $table->string('origin', 20)->default('purchased');
            // 'male' | 'female' | 'unknown'。販売時に区別するまで NULL
            $table->string('gender', 10)->nullable();
            $table->text('comment')->nullable();
            $table->boolean('is_sold')->default(false);
            // 明示的に販売可にする運用（誤販売防止）
            $table->boolean('is_sellable')->default(false);
            $table->softDeletes();
            // 分割順序の担保に必須
            $table->timestamps();

            // 在庫算出クエリが常に叩く。最重要
            $table->index(['product_id', 'grade', 'is_sellable']);
            $table->index('parent_id');

            // マージしない方針のため、同一 (product_id, grade) が複数存在するのが正常。
            // UNIQUE は張らない
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('parent_id')->references('id')->on('creatures')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creatures');
    }
};
