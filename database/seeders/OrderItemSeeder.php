<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 売却済み（is_sold = true）の個体を注文明細に割り当てる。
 * creature_id は「販売後に分割されたレコード」を指す、という定義どおり、
 * CreatureSeeder が分割で作った売却側のレコードだけを参照する。
 * 明細を入れ終わったあとに orders の金額を実額へ更新する。
 */
class OrderItemSeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 4, 1, 12, 0, 0);

        $orderIds = DB::table('orders')->orderBy('id')->pluck('id')->all();
        $orderCount = count($orderIds);

        $products = DB::table('products')->get(['id', 'name', 'base_price'])->keyBy('id');

        $soldCreatures = DB::table('creatures')
            ->where('is_sold', true)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'product_id', 'quantity', 'grade', 'gender', 'status', 'price_adjustment']);

        foreach ($soldCreatures as $i => $creature) {
            $product   = $products[$creature->product_id];
            $orderId   = $orderIds[$i % $orderCount];
            $unitPrice = (int) $product->base_price + (int) $creature->price_adjustment;
            $quantity  = max(1, (int) $creature->quantity);
            $at        = (clone $base)->addHours($i);

            DB::table('order_items')->insert([
                'order_id'            => $orderId,
                'product_id'          => $creature->product_id,
                'creature_id'         => $creature->id,
                // 購入時点のスナップショット
                'product_name'        => $product->name,
                'attributes'          => json_encode([
                    'grade'  => $creature->grade,
                    'gender' => $creature->gender,
                    'status' => $creature->status,
                ], JSON_UNESCAPED_UNICODE),
                'quantity'            => $quantity,
                'purchase_unit_price' => $unitPrice,
                'purchase_subtotal'   => $unitPrice * $quantity,
                'created_at'          => $at,
                'updated_at'          => $at,
            ]);
        }

        // 明細の合計を注文へ反映する。base_price は税込なので tax_amount は内税額
        foreach ($orderIds as $orderId) {
            $subtotal = (int) DB::table('order_items')->where('order_id', $orderId)->sum('purchase_subtotal');
            $shipping = (int) DB::table('orders')->where('id', $orderId)->value('shipping_fee');
            $total    = $subtotal + $shipping;

            DB::table('orders')->where('id', $orderId)->update([
                'subtotal'    => $subtotal,
                'total_price' => $total,
                'tax_amount'  => intdiv($total * 10, 110),
            ]);
        }
    }
}
