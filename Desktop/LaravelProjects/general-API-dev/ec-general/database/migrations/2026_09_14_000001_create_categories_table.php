<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            // 自己参照。カテゴリの階層構造を作る
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('name', 100);
            $table->text('description')->nullable();
            // URL表示用
            $table->string('slug', 100);
            $table->integer('sort_order')->default(0);
            // 代表種の配列
            $table->json('major_species')->nullable();
            $table->softDeletes();
            $table->timestamps();

            // MySQL は UNIQUE 中の NULL を別物として扱うため、生存レコード同士だけ衝突する
            $table->unique(['slug', 'deleted_at']);
            $table->index('parent_id');

            $table->foreign('parent_id')->references('id')->on('categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
