<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_tags', function (Blueprint $table) {
            // id は作らない。複合主キーで一意性を担保する
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('tag_id');
            $table->timestamps();

            $table->primary(['product_id', 'tag_id']);
            // 複合主キーの左端が product_id なので、tag からの逆引き用に別途必要
            $table->index('tag_id');

            $table->foreign('product_id')->references('id')->on('products')->restrictOnDelete();
            $table->foreign('tag_id')->references('id')->on('tags')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tags');
    }
};
