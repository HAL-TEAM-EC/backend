<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * 外部キーの依存関係順に流す。マイグレーションの作成順と同じ。
     * 認証は別APIサーバー側にあり、このDBに users テーブルは存在しないため
     * ユーザーのシードは行わない（orders.user_id / carts.user_id は外部IDを保持するだけ）。
     */
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            SpeciesSeeder::class,
            ProductSeeder::class,
            CreatureSeeder::class,
            SetSaleSeeder::class,
            TagSeeder::class,
            ProductTagSeeder::class,
            ImageSeeder::class,
            OrderSeeder::class,
            OrderItemSeeder::class,
            CartSeeder::class,
        ]);
    }
}
