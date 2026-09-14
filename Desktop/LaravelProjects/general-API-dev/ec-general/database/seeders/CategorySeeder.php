<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 3階層のカテゴリを生成する。
 * 「階層構造にあるテーブルは子を多く」の方針どおり L1:6 / L2:18 / L3:36 件。
 */
class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $base = Carbon::create(2026, 1, 10, 10, 0, 0);
        $ids  = [];
        $seq  = 0;

        $insert = function (?string $parentSlug, string $slug, string $name, string $desc, array $major, int $sort, bool $deleted = false) use (&$ids, &$seq, $base): void {
            $at = (clone $base)->addMinutes($seq++);
            $ids[$slug] = DB::table('categories')->insertGetId([
                'parent_id'     => $parentSlug ? $ids[$parentSlug] : null,
                'name'          => $name,
                'description'   => $desc,
                'slug'          => $slug,
                'sort_order'    => $sort,
                'major_species' => json_encode($major, JSON_UNESCAPED_UNICODE),
                'deleted_at'    => $deleted ? (clone $at)->addDays(30) : null,
                'created_at'    => $at,
                'updated_at'    => $at,
            ]);
        };

        // ---- L1 (6件) ----
        $l1 = [
            ['fish',       '魚類',     '水中で飼育する観賞魚全般。',                 ['ベタ', 'グッピー', 'メダカ']],
            ['insect',     '昆虫',     'クワガタ・カブトムシを中心とした飼育昆虫。', ['オオクワガタ', 'ヘラクレスオオカブト']],
            ['amphibian',  '両生類',   'カエル・イモリなど水辺で暮らす生き物。',     ['ベルツノガエル', 'ウーパールーパー']],
            ['crustacean', '甲殻類',   'エビ・カニ・ザリガニなどの甲殻類。',         ['レッドビーシュリンプ', 'ヤマトヌマエビ']],
            ['reptile',    '爬虫類',   'ヤモリ・トカゲ・ヘビなどの爬虫類。',         ['ヒョウモントカゲモドキ', 'コーンスネーク']],
            ['mollusk',    '軟体動物', '巻貝・カタツムリなどの軟体動物。',           ['イシマキガイ', 'ヒメタニシ']],
        ];
        foreach ($l1 as $i => [$slug, $name, $desc, $major]) {
            $insert(null, $slug, $name, $desc, $major, $i + 1);
        }

        // ---- L2 (18件) ----
        $l2 = [
            'fish' => [
                ['tropical-fish', '熱帯魚', '加温飼育が基本の熱帯性の魚。', ['ベタ', 'グッピー']],
                ['medaka',        'メダカ', '屋外飼育もできる日本の小型魚。', ['幹之メダカ']],
                ['goldfish',      '金魚',   '日本の伝統的な観賞魚。', ['和金', 'らんちゅう']],
            ],
            'insect' => [
                ['stag-beetle',       'クワガタ',   '大顎が特徴の甲虫。', ['オオクワガタ']],
                ['rhinoceros-beetle', 'カブトムシ', '角を持つ大型甲虫。', ['ヘラクレスオオカブト']],
                ['other-insects',     'その他昆虫', 'カマキリ・ナナフシなど。', ['ハラビロカマキリ']],
            ],
            'amphibian' => [
                ['frog',            'カエル',               '無尾目の両生類。', ['ベルツノガエル']],
                ['newt-salamander', 'イモリ・サンショウウオ', '有尾目の両生類。', ['アカハライモリ', 'ウーパールーパー']],
                ['toad',            'ヒキガエル',            '陸棲傾向の強いカエル。', ['ニホンヒキガエル']],
            ],
            'crustacean' => [
                ['shrimp',   'エビ',     '淡水性の観賞エビ。', ['レッドビーシュリンプ']],
                ['crab',     'カニ',     '日本の淡水ガニなど。', ['サワガニ']],
                ['crayfish', 'ザリガニ', '飼育しやすい大型甲殻類。', ['アメリカザリガニ']],
            ],
            'reptile' => [
                ['gecko',  'ヤモリ',   '夜行性の小型爬虫類。', ['ヒョウモントカゲモドキ']],
                ['lizard', 'トカゲ',   '日中活動する爬虫類。', ['フトアゴヒゲトカゲ']],
                ['snake',  'ヘビ',     '飼育入門種の多いヘビ。', ['コーンスネーク']],
            ],
            'mollusk' => [
                ['snail',         '巻貝',       '水槽の苔取り役。', ['イシマキガイ']],
                ['pond-snail',    'タニシ',     '日本の淡水巻貝。', ['ヒメタニシ']],
                ['other-mollusk', 'その他軟体', '陸棲の巻貝など。', ['ニホンマイマイ']],
            ],
        ];
        foreach ($l2 as $parent => $rows) {
            foreach ($rows as $i => [$slug, $name, $desc, $major]) {
                $insert($parent, $slug, $name, $desc, $major, $i + 1);
            }
        }

        // ---- L3 (36件。末尾2件は論理削除済み) ----
        $l3 = [
            'tropical-fish' => [
                ['betta',       'ベタ',       'ヒレの美しい単独飼育向けの熱帯魚。', ['ベタ・ハーフムーン']],
                ['guppy',       'グッピー',   '繁殖が容易な卵胎生メダカ。',         ['ドイツイエロータキシード']],
                ['neon-tetra',  'ネオンテトラ', '群泳が映える小型カラシン。',       ['ネオンテトラ']],
                ['pleco',       'プレコ',     '苔取り役としても人気のナマズ。',     ['ブッシープレコ']],
            ],
            'medaka' => [
                ['improved-medaka', '改良メダカ', '品種改良された観賞用メダカ。', ['幹之メダカ', '楊貴妃メダカ']],
                ['wild-medaka',     '野生メダカ', '在来の野生型メダカ。',         ['ニホンメダカ']],
            ],
            'goldfish' => [
                ['wakin',  '和金',     '最も丈夫な金魚。',         ['和金']],
                ['ranchu', 'らんちゅう', '背びれのない金魚の王様。', ['らんちゅう']],
            ],
            'stag-beetle' => [
                ['giant-stag', 'オオクワガタ',     '長寿で人気の大型クワガタ。', ['オオクワガタ']],
                ['saw-stag',   'ノコギリクワガタ', '湾曲した大顎が特徴。',       ['ノコギリクワガタ']],
                ['flat-stag',  'ヒラタクワガタ',   '力強い体格のクワガタ。',     ['ヒラタクワガタ']],
            ],
            'rhinoceros-beetle' => [
                ['japanese-rhino', '国産カブト',   '日本の夏の定番。',       ['カブトムシ']],
                ['hercules',       'ヘラクレス',   '世界最大級のカブトムシ。', ['ヘラクレスオオカブト']],
                ['caucasus',       'コーカサス',   '三本角の大型種。',       ['コーカサスオオカブト']],
            ],
            'other-insects' => [
                ['mantis',       'カマキリ', '生き餌を捕食する肉食昆虫。', ['ハラビロカマキリ']],
                ['stick-insect', 'ナナフシ', '枝に擬態する昆虫。',         ['ナナフシモドキ']],
            ],
            'frog' => [
                ['horned-frog',      'ツノガエル',   '動かず待ち伏せる人気種。', ['ベルツノガエル']],
                ['poison-dart-frog', 'ヤドクガエル', '鮮やかな体色の小型種。',   ['キオビヤドクガエル']],
            ],
            'newt-salamander' => [
                ['fire-belly-newt', 'アカハライモリ',   '日本の在来イモリ。',         ['アカハライモリ']],
                ['axolotl',         'ウーパールーパー', '幼形成熟するサンショウウオ。', ['リューシスティック']],
            ],
            'toad' => [
                ['japanese-toad', 'ニホンヒキガエル', '陸上飼育の大型ガエル。', ['ニホンヒキガエル', 'アズマヒキガエル']],
            ],
            'shrimp' => [
                ['bee-shrimp',   'ビーシュリンプ', '紅白の模様が美しい小型エビ。', ['レッドビーシュリンプ']],
                ['amano-shrimp', 'ヤマトヌマエビ', '苔取り能力の高いエビ。',       ['ヤマトヌマエビ']],
            ],
            'crab' => [
                ['japanese-freshwater-crab', 'サワガニ', '日本の清流にすむカニ。', ['サワガニ']],
            ],
            'crayfish' => [
                ['red-swamp-crayfish', 'アメリカザリガニ', '丈夫で飼育しやすい。',   ['アメリカザリガニ']],
                ['signal-crayfish',    'ウチダザリガニ',   '冷水性の大型ザリガニ。', ['ウチダザリガニ']],
            ],
            'gecko' => [
                ['leopard-gecko', 'ヒョウモントカゲモドキ', '爬虫類入門の定番。', ['ヒョウモントカゲモドキ']],
                ['crested-gecko', 'クレステッドゲッコー',   '樹上性のヤモリ。',   ['クレステッドゲッコー']],
            ],
            'lizard' => [
                ['bearded-dragon', 'フトアゴヒゲトカゲ', '人に慣れやすい中型トカゲ。', ['フトアゴヒゲトカゲ']],
            ],
            'snake' => [
                ['corn-snake',  'コーンスネーク',   '色彩変異が豊富な入門種。', ['コーンスネーク']],
                ['ball-python', 'ボールパイソン',   'おとなしい中型パイソン。', ['ボールパイソン']],
            ],
            'snail' => [
                ['nerite-snail', 'イシマキガイ', 'ガラス面の苔取りに最適。', ['イシマキガイ']],
            ],
            'pond-snail' => [
                ['japanese-trapdoor-snail', 'ヒメタニシ', '水質浄化にも役立つ巻貝。', ['ヒメタニシ']],
            ],
            'other-mollusk' => [
                ['land-snail', 'カタツムリ', '陸棲の巻貝。', ['ニホンマイマイ']],
            ],
        ];
        foreach ($l3 as $parent => $rows) {
            foreach ($rows as $i => [$slug, $name, $desc, $major]) {
                $insert($parent, $slug, $name, $desc, $major, $i + 1);
            }
        }

        // 論理削除済みカテゴリ。UNIQUE(slug, deleted_at) の挙動確認用に種族は紐づけない
        $insert('tropical-fish', 'discontinued-killifish', '取扱終了：卵生メダカ', '取扱を終了したカテゴリ。', [], 90, true);
        $insert('other-insects', 'discontinued-leaf-beetle', '取扱終了：ハムシ類', '取扱を終了したカテゴリ。', [], 91, true);
    }
}
