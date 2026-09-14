<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('set_sales', function (Blueprint $table) {
            $table->id();
            // セット親
            $table->unsignedBigInteger('product_id');
            // セット構成要素
            $table->unsignedBigInteger('set_product_id');
            // セットに含まれる個数
            $table->unsignedInteger('quantity')->default(1);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['product_id', 'set_product_id', 'deleted_at']);
            $table->index('set_product_id');

            // 自分自身をセットに含める循環の防止はアプリ側で検証すること
            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('set_product_id')->references('id')->on('products')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('set_sales');
    }
};
