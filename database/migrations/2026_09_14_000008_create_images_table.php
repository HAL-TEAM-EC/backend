<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            // ポリモーフィック。imageable_type / imageable_id と複合インデックスを張る。
            // 参照先が複数テーブルにまたがるため FK 制約は張れない
            $table->morphs('imageable');
            // 外部ストレージのパス
            $table->string('path', 512);
            $table->integer('sort_order')->default(0);
            // 同一 imageable に true が複数入らないようアプリ側で担保すること
            $table->boolean('is_primary')->default(false);
            $table->string('alt', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
