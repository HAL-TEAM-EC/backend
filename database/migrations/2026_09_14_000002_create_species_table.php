<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('species', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->unsignedBigInteger('category_id');
            // 一覧表示用の短文
            $table->string('short_comment', 255)->nullable();
            // 生態等の詳細
            $table->text('description')->nullable();
            // おすすめ度1〜5。ユーザーには表示せず、お勧め順の並び替えに使う
            $table->unsignedTinyInteger('recommends')->nullable();
            // スタッフコメント
            $table->text('long_comment')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('category_id');

            $table->foreign('category_id')->references('id')->on('categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('species');
    }
};
