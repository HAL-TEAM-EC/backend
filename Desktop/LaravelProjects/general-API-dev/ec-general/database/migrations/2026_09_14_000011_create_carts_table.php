<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table) {
            $table->id();
            // 認証は別APIサーバー側。このDBに users テーブルは存在しないため FK は張らない
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('product_id');
            // creatures.grade と同じ型・同じ値域。creature_id が入る場合も必ず値を入れる
            // （その creature が売れた時の代替候補探索に使う）
            $table->string('grade', 30)->default('standard');
            // 識別個体を名指しで選んだ時のみ入る。
            // quantity >= 2 の個体群から買う場合は NULL のままにし、
            // 注文確定時に (product_id, grade) から優先順位で解決する
            $table->unsignedBigInteger('creature_id')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            // 放棄カートの掃除に使う
            $table->timestamps();

            $table->index('user_id');
            $table->index(['product_id', 'grade']);

            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('creature_id')->references('id')->on('creatures')->restrictOnDelete();

            // creature_id が NULL 可のため MySQL では UNIQUE が重複防止に機能しない。
            // 同一行の統合はアプリ側で処理する
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carts');
    }
};
