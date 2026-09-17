<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 注文を12件生成する。
 * 金額（subtotal / total_price / tax_amount）はここでは 0 で作り、
 * OrderItemSeeder が明細を入れたあとに実額へ更新する。
 * user_id は外部の認証APIサーバーが持つIDなので FK は張られていない。NULL はゲスト注文。
 */
class OrderSeeder extends Seeder
{
    /**
     * 作成する注文数。
     * 明細は売却済みの個体に1対1で対応するので、
     * 明細ゼロの注文が出ないよう売却済み個体数より少なめにしてある。
     */
    private const ORDER_COUNT = 12;

    public function run(): void
    {
        $base = Carbon::create(2026, 4, 1, 11, 0, 0);

        $shipping = [
            ['北海道', '札幌市北区', '北7条西1-2-3', 'グランドメゾン札幌 501', '060-0807', '011-1234-5678', '佐藤 健一', 'サトウ ケンイチ'],
            ['青森県', '青森市新町', '1-4-8', null, '030-0801', '017-234-5678', '高橋 美咲', 'タカハシ ミサキ'],
            ['宮城県', '仙台市青葉区', '中央2-9-10', 'センダイビル 3F', '980-0021', '022-345-6789', '伊藤 大輔', 'イトウ ダイスケ'],
            ['東京都', '千代田区', '丸の内1-1-1', null, '100-0005', '03-1234-5678', '渡辺 彩', 'ワタナベ アヤ'],
            ['東京都', '世田谷区', '三軒茶屋2-11-22', 'サンチャコーポ 203', '154-0024', '03-2345-6789', '山本 拓也', 'ヤマモト タクヤ'],
            ['神奈川県', '横浜市西区', 'みなとみらい3-6-1', null, '220-0012', '045-345-6789', '中村 優子', 'ナカムラ ユウコ'],
            ['埼玉県', 'さいたま市大宮区', '桜木町1-7-5', 'オオミヤハイツ 704', '330-0854', '048-456-7890', '小林 翔', 'コバヤシ ショウ'],
            ['千葉県', '千葉市中央区', '富士見2-3-1', null, '260-0015', '043-567-8901', '加藤 直樹', 'カトウ ナオキ'],
            ['新潟県', '新潟市中央区', '万代3-1-1', 'バンダイレジデンス 102', '950-0088', '025-678-9012', '吉田 咲', 'ヨシダ サキ'],
            ['静岡県', '静岡市葵区', '呉服町1-5-9', null, '420-0031', '054-789-0123', '山田 悠人', 'ヤマダ ユウト'],
            ['愛知県', '名古屋市中区', '栄3-15-33', 'サカエタワー 1201', '460-0008', '052-890-1234', '佐々木 亜美', 'ササキ アミ'],
            ['京都府', '京都市下京区', '烏丸通四条下ル1-2', null, '600-8008', '075-901-2345', '松本 涼', 'マツモト リョウ'],
            ['大阪府', '大阪市北区', '梅田2-4-9', 'ウメダプラザ 806', '530-0001', '06-6012-3456', '井上 健太', 'イノウエ ケンタ'],
            ['兵庫県', '神戸市中央区', '三宮町1-8-1', null, '650-0021', '078-123-4567', '木村 千夏', 'キムラ チナツ'],
            ['広島県', '広島市中区', '紙屋町1-3-2', 'カミヤチョウビル 5F', '730-0031', '082-234-5678', '林 大和', 'ハヤシ ヤマト'],
            ['福岡県', '福岡市博多区', '博多駅前2-1-1', null, '812-0011', '092-345-6789', '清水 真央', 'シミズ マオ'],
            ['熊本県', '熊本市中央区', '手取本町1-1', 'テトリマンション 301', '860-0808', '096-456-7890', '森 陸', 'モリ リク'],
            ['沖縄県', '那覇市おもろまち', '4-3-1', null, '900-0006', '098-567-8901', '池田 陽菜', 'イケダ ヒナ'],
        ];

        // status は 'pending' / 'paid' / 'preparing' / 'shipped' / 'delivered' / 'cancelled'
        $statuses = [
            'delivered', 'delivered', 'shipped', 'paid', 'delivered', 'preparing',
            'shipped', 'delivered', 'paid', 'cancelled', 'delivered', 'shipped',
            'preparing', 'delivered', 'paid', 'pending', 'delivered', 'shipped',
        ];
        $payments = ['credit_card', 'credit_card', 'bank_transfer', 'cod'];

        foreach (array_slice($shipping, 0, self::ORDER_COUNT) as $i => [$pref, $city, $line1, $line2, $postal, $phone, $name, $kana]) {
            $at = (clone $base)->addDays($i)->addHours($i % 7);

            DB::table('orders')->insert([
                'order_number'           => sprintf('ORD-2026-%05d', $i + 1),
                // 先頭2件はゲスト注文として user_id を持たせない
                'user_id'                => $i < 2 ? null : 100 + $i,
                'payment_method'         => $payments[$i % count($payments)],
                'status'                 => $statuses[$i],
                'subtotal'               => 0,
                'shipping_fee'           => $i % 4 === 0 ? 0 : 880,
                'total_price'            => 0,
                'tax_amount'             => 0,
                'shipping_name'          => $name,
                'shipping_name_kana'     => $i % 5 === 3 ? null : $kana,
                'shipping_postal_code'   => $postal,
                'shipping_prefecture'    => $pref,
                'shipping_city'          => $city,
                'shipping_address_line1' => $line1,
                'shipping_address_line2' => $line2,
                'shipping_phone'         => $phone,
                'note'                   => $i % 6 === 0 ? '生体のため、到着時間を指定します。午前中着でお願いします。' : null,
                'created_at'             => $at,
                'updated_at'             => $at,
            ]);
        }
    }
}
