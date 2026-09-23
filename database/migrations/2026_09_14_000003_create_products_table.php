<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // セット商品は種を持たないため NULL 許容
            $table->unsignedBigInteger('species_id')->nullable();
            // 成長段階の名前。「卵」「稚魚」等
            $table->string('growth_stage_name', 50);
            $table->unsignedSmallInteger('growth_stage_order');
            // ユーザー表示名
            $table->string('name', 255);
            $table->text('description')->nullable();
            // 管理用
            $table->text('admin_note')->nullable();
            // 円。税込
            $table->unsignedInteger('base_price');
            // 最小注文数 (minimum order quantity)
            $table->unsignedInteger('moq_number')->default(1);
            $table->softDeletes();
            $table->timestamps();

            // species_id = NULL のセット商品同士は MySQL の仕様上この UNIQUE で弾けない。
            // セット商品の重複はアプリ側でチェックすること
            $table->unique(['species_id', 'growth_stage_name', 'deleted_at']);
            $table->index('species_id');

            $table->foreign('species_id')->references('id')->on('species')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
