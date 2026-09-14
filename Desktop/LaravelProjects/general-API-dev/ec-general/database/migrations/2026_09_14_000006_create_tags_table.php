<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            // #RRGGBB 形式
            $table->string('color_code', 7)->default('#000000');
            $table->string('slug', 50);
            $table->timestamps();

            // 論理削除なしのテーブルなので単独 UNIQUE でよい
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tags');
    }
};
