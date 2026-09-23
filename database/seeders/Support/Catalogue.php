<?php

namespace Database\Seeders\Support;

/**
 * シーダー共通のマスタ定義。
 *
 * カテゴリ・種族・成長段階・画像ファイル名を1か所にまとめてある。
 * 各シーダーがここを参照することで、種族と画像の対応がずれないようにしている。
 *
 * 【画像の扱い】
 * 実ファイルは public/image/<フォルダ>/<種族>-01.jpg 〜 -03.jpg に置いてあり、
 * 1種族あたり3枚ある。images.path には public/ からの相対パスを入れるので、
 * IMAGE_ROOT は 'image'（先頭に public/ は付けない）。
 * この3枚は「同じ種族の別個体」の写真なので、識別個体（quantity = 1）を
 * 持つ種族では 1枚 = 1個体 として creatures に紐づける。
 * 商品・カテゴリに出す写真は使い回してよい（-01 を代表画像として使う）。
 * 識別個体を持たない種族は、3枚とも種族の画像として登録する。
 *
 * ansuriumu-03 と utubokadura-03 だけ拡張子が大文字の .JPG。
 * Linux はパスの大小文字を区別するので、実ファイル名のまま保持すること。
 */
final class Catalogue
{
    /**
     * 画像フォルダのルート。
     * 実体は public/image/ だが、images.path には public/ からの相対パスを
     * 入れるため 'public' は含めない。この値がそのまま公開URLのパスになる。
     */
    public const IMAGE_ROOT = 'image';

    /**
     * 最上位カテゴリ（4種）。key => [表示名, 画像フォルダ, 説明, 代表種]
     *
     * @return array<string, array{name:string, dir:string, description:string, major:list<string>}>
     */
    public static function rootCategories(): array
    {
        return [
            'fish' => [
                'name'        => '魚',
                'dir'         => 'fishes',
                'description' => '観賞魚全般。熱帯魚から日本の魚まで取り扱っています。',
                'major'       => ['アロワナ', 'ベタ', '錦鯉'],
            ],
            'plant' => [
                'name'        => '植物',
                'dir'         => 'flowers',
                'description' => '観葉植物・着生植物・食虫植物など。',
                'major'       => ['モンステラ', 'ビカクシダ', '胡蝶蘭'],
            ],
            'reptile' => [
                'name'        => '爬虫類',
                'dir'         => 'reptiles',
                'description' => 'ヘビ・トカゲ・ヤモリ・カメ。飼育設備のご相談も承ります。',
                'major'       => ['ボールパイソン', 'フトアゴヒゲトカゲ', 'ヒョウモントカゲモドキ'],
            ],
            'insect' => [
                'name'        => '昆虫',
                'dir'         => 'insects',
                'description' => 'クワガタ・カブトムシ。国産種から外国産の大型種まで。',
                'major'       => ['ヘラクレスオオカブト', 'オオクワガタ', 'ニジイロクワガタ'],
            ],
        ];
    }

    /**
     * 下位カテゴリ。key => [親, 表示名, 説明]
     *
     * @return array<string, array{parent:string, name:string, description:string}>
     */
    public static function subCategories(): array
    {
        return [
            'tropical-fish' => ['parent' => 'fish', 'name' => '熱帯魚', 'description' => '加温飼育が基本の熱帯性の魚。'],
            'marine-fish'   => ['parent' => 'fish', 'name' => '海水魚・汽水魚', 'description' => '海水・汽水で飼育する魚。'],
            'japanese-fish' => ['parent' => 'fish', 'name' => '日本の魚', 'description' => '金魚・錦鯉など日本で親しまれてきた魚。'],

            'foliage-plant'    => ['parent' => 'plant', 'name' => '観葉植物', 'description' => '葉を楽しむ室内向けの植物。'],
            'epiphyte'         => ['parent' => 'plant', 'name' => '着生植物', 'description' => '樹木や岩に着生して育つ植物。'],
            'carnivorous-plant'=> ['parent' => 'plant', 'name' => '食虫植物', 'description' => '虫を捕らえて養分にする植物。'],
            'flowering-plant'  => ['parent' => 'plant', 'name' => '花もの', 'description' => '花を楽しむ植物。'],

            'snake'  => ['parent' => 'reptile', 'name' => 'ヘビ', 'description' => '無毒で飼育しやすい種を中心に。'],
            'lizard' => ['parent' => 'reptile', 'name' => 'トカゲ', 'description' => '日中活動する中〜大型のトカゲ。'],
            'gecko'  => ['parent' => 'reptile', 'name' => 'ヤモリ', 'description' => '夜行性の小型爬虫類。'],
            'turtle' => ['parent' => 'reptile', 'name' => 'カメ', 'description' => '水棲・半水棲のカメ。'],

            'stag-beetle'       => ['parent' => 'insect', 'name' => 'クワガタ', 'description' => '大顎が特徴の甲虫。'],
            'rhinoceros-beetle' => ['parent' => 'insect', 'name' => 'カブトムシ', 'description' => '角を持つ大型甲虫。'],
        ];
    }

    /**
     * 種族40件。画像ファイル名は image/<dir>/ の実ファイル名をそのまま持つ。
     *
     * identified = true の種族は、3枚の写真それぞれを別個体として creatures に登録する。
     * false の種族は個体群（quantity >= 2）として在庫を持ち、3枚は種族の画像にする。
     *
     * price は成体（最終成長段階）の税込価格。
     *
     * @return list<array{
     *     slug:string, name:string, category:string, dir:string, files:list<string>,
     *     recommends:int|null, short:string, description:string, long:string,
     *     price:int, identified:bool
     * }>
     */
    public static function species(): array
    {
        $rows = [
            // ---- 魚 ----
            ['arowana', 'アジアアロワナ', 'tropical-fish', 'fishes', 5, '古代魚の王様。単独飼育向け。', '大型に育つため150cm以上の水槽が必要。飛び出し防止の蓋は必須。適水温28度前後。', '一生モノの一匹。設備を整えてからお迎えください。', 48000, true],
            ['beta', 'ベタ', 'tropical-fish', 'fishes', 5, 'ヒレの美しい単独飼育向けの熱帯魚。', 'オス同士は激しく争うため必ず1匹ずつ飼育する。水流を嫌うのでフィルターは弱めに。', '初めての一匹に一番おすすめです。小さな容器でも飼えます。', 2800, false],
            ['dhiskasu', 'ディスカス', 'tropical-fish', 'fishes', 4, '熱帯魚の女王と呼ばれる円盤状の魚。', '水質に敏感で、こまめな水換えが必要。群れで飼うと落ち着きやすい。', '手はかかりますが、育て上げた時の満足感は格別です。', 12000, false],
            ['ennzeru', 'エンゼルフィッシュ', 'tropical-fish', 'fishes', 4, '優雅に泳ぐ定番の熱帯魚。', '成長すると縄張り意識が強くなる。水草水槽にもよく映える。', '大きな水槽でゆったり泳がせてあげてください。', 1800, false],
            ['hugu', 'ミドリフグ', 'marine-fish', 'fishes', 3, '愛嬌のある表情の汽水フグ。', '成長に伴い汽水〜海水へ移行する。歯が伸びるため貝類を与えるとよい。', '人によく慣れます。餌をねだる姿が可愛いです。', 1500, false],
            ['kingyo', '金魚', 'japanese-fish', 'fishes', 4, '日本の伝統的な観賞魚。', '丈夫で飼育しやすい。大きく育つため60cm以上の水槽を推奨。', '縁日の金魚も、ちゃんと飼えば10年以上生きます。', 1200, false],
            ['kumanomi', 'カクレクマノミ', 'marine-fish', 'fishes', 5, '海水魚入門の定番。', '人工飼料によく餌付く。イソギンチャクが無くても飼育できる。', '海水魚を始めるならこの子から。', 3800, false],
            ['neontetora', 'ネオンテトラ', 'tropical-fish', 'fishes', 5, '群泳が映える小型カラシン。', '青と赤のラインが特徴。10匹以上の群れで飼うと本来の美しさが出る。', '水草水槽の定番。とにかく丈夫です。', 300, false],
            ['nisikigoi', '錦鯉', 'japanese-fish', 'fishes', 5, '泳ぐ宝石と呼ばれる日本の鯉。', '池飼育が基本。大型に育つため十分な水量が必要。', '模様の出方は一匹ずつ違います。実物を見て選んでください。', 25000, true],
            ['poriputerusu', 'ポリプテルス', 'tropical-fish', 'fishes', 4, '古代魚らしい姿の底棲魚。', '肺呼吸もするため水面に空間が必要。脱走名人なので蓋は必須。', '渋い魅力があります。蓋だけは忘れずに。', 6800, false],

            // ---- 植物 ----
            ['aguraonema', 'アグラオネマ', 'foliage-plant', 'flowers', 4, '斑の入り方が美しい観葉植物。', '耐陰性が高く室内向き。冬は水やりを控えめにする。', '暗めの部屋でも育つので、置き場所を選びません。', 4800, false],
            ['ansuriumu', 'アンスリウム', 'flowering-plant', 'flowers', 4, '赤い仏炎苞が印象的な花もの。', '明るい日陰を好む。高温多湿を好み、乾燥には弱い。', '花持ちが良く、長く楽しめます。', 3800, false],
            ['arokasia', 'アロカシア', 'foliage-plant', 'flowers', 4, '矢じり型の葉が特徴的な観葉植物。', '直射日光を避けた明るい場所へ。冬は落葉して休眠することがある。', '葉脈の模様が本当に綺麗です。', 5800, false],
            ['bikakusida', 'ビカクシダ', 'epiphyte', 'flowers', 5, '鹿の角のような葉を持つ着生シダ。', '板付けや吊り下げで育てる。風通しの良い場所を好む。', '仕立て方で個性が出ます。一株ずつ姿が違います。', 8800, true],
            ['firodendoron', 'フィロデンドロン', 'foliage-plant', 'flowers', 4, '種類の多い人気の観葉植物。', 'つる性・自立性など品種が幅広い。過湿を避けること。', '育てやすさと見栄えのバランスが良いです。', 6800, false],
            ['jewelorchid', 'ジュエルオーキッド', 'epiphyte', 'flowers', 4, '葉脈が宝石のように輝く小型ラン。', '高湿度を好むためテラリウム向き。直射日光は避ける。', 'テラリウムの主役になります。', 3200, false],
            ['kotyouran', '胡蝶蘭', 'flowering-plant', 'flowers', 5, '贈答でも定番の高級ラン。', '水やりは根が乾いてから。直射日光を避けた明るい室内で育てる。', '花が終わっても、育て続ければまた咲きます。', 9800, true],
            ['montesra', 'モンステラ', 'foliage-plant', 'flowers', 5, '切れ込みの入った葉が人気の観葉植物。', '成長が早く大型化する。支柱を立てると姿良く育つ。', '一鉢あるだけで部屋の雰囲気が変わります。', 4200, false],
            ['rose', 'バラ', 'flowering-plant', 'flowers', 3, '言わずと知れた花の女王。', '日当たりと風通しが重要。定期的な剪定と防除が必要。', '手をかけたぶんだけ応えてくれます。', 2800, false],
            ['utubokadura', 'ウツボカズラ', 'carnivorous-plant', 'flowers', 4, '袋状の捕虫器を付ける食虫植物。', '高温多湿を好む。捕虫器の中の水は捨てないこと。', '袋が膨らむ瞬間は何度見ても楽しいです。', 3600, false],

            // ---- 爬虫類 ----
            ['aodaisyou', 'アオダイショウ', 'snake', 'reptiles', 3, '日本を代表する在来のヘビ。', '無毒でおとなしい。餌は冷凍マウス。脱走に注意。', '日本の気候に合っているので管理が楽です。', 12000, true],
            ['bo-rupaison', 'ボールパイソン', 'snake', 'reptiles', 5, 'おとなしい中型のパイソン。', '驚くと体を丸めるのが名前の由来。適度な湿度を保つこと。', 'ずっしりした重みがあります。モルフも豊富。', 38000, true],
            ['greeniguana', 'グリーンイグアナ', 'lizard', 'reptiles', 3, '草食性の大型トカゲ。', '最終的に全長1.5mを超える。大型ケージと紫外線ライトが必須。', '大きくなります。設備を用意できる方だけお迎えください。', 18000, true],
            ['hutoagohigetokage', 'フトアゴヒゲトカゲ', 'lizard', 'reptiles', 5, '人に慣れやすい中型トカゲ。', '紫外線ライトとバスキングライトが必須。野菜と昆虫の両方を食べる。', '設備は要りますが、その分よく懐きます。', 24000, true],
            ['hyoumontokage', 'ヒョウモントカゲモドキ', 'gecko', 'reptiles', 5, '爬虫類飼育の定番種。', 'まぶたがあり瞬きをする。ハンドリングにも慣れやすい。適温28度前後。', '爬虫類の最初の一匹として自信を持っておすすめします。', 19800, true],
            ['kamereon', 'エボシカメレオン', 'lizard', 'reptiles', 3, '体色を変える樹上性のトカゲ。', '通気性の高いケージと、流れる水を用意する。ハンドリングには向かない。', '見ているだけで楽しい種です。飼育難度は高めです。', 28000, true],
            ['ko-nn', 'コーンスネーク', 'snake', 'reptiles', 5, '色彩変異が豊富なヘビの入門種。', '無毒でおとなしい。餌は冷凍マウスで週1回の給餌で足りる。', 'ヘビの入門種として最適です。', 16000, true],
            ['kuresuted', 'クレステッドゲッコー', 'gecko', 'reptiles', 4, '樹上性で立体飼育が楽しいヤモリ。', '高さのあるケージが必要。専用の人工飼料だけで飼育できる。', '餌が人工飼料で済むのが最大の利点です。', 22000, true],
            ['nihonisigame', 'ニホンイシガメ', 'turtle', 'reptiles', 4, '日本固有の半水棲ガメ。', '水場と陸場の両方が必要。紫外線に当てること。', '在来種です。絶対に野外に放さないでください。', 8800, true],
            ['nihonnyamori', 'ニホンヤモリ', 'gecko', 'reptiles', 2, '家の守り神と呼ばれる身近なヤモリ。', '生き餌を食べる。夜行性で昼間は物陰に隠れる。', '素朴ですが観察していて飽きません。', 2800, true],

            // ---- 昆虫 ----
            ['girafanoko', 'ギラファノコギリクワガタ', 'stag-beetle', 'insects', 5, '世界最長のクワガタ。', '大顎を含めた全長は120mmを超える。気性が荒いため単独飼育。', '長さの迫力は随一です。', 8800, true],
            ['gohonduno', 'ゴホンヅノカブト', 'rhinoceros-beetle', 'insects', 3, '5本の角を持つ個性的なカブトムシ。', '低温を好むため夏場の温度管理が必要。', '角の造形が面白い種です。', 6800, false],
            ['herakuresu', 'ヘラクレスオオカブト', 'rhinoceros-beetle', 'insects', 5, '世界最大級のカブトムシ。', '最大で180mmを超える。幼虫期間は1年半程度と長い。', '当店の看板種。大型個体は入荷次第すぐ売り切れます。', 28000, true],
            ['kabuto', 'カブトムシ', 'rhinoceros-beetle', 'insects', 4, '日本の夏の定番。', '幼虫は腐葉土の中で育つ。成虫の寿命は2〜3か月。', '産卵から羽化まで一通り観察できる入門種です。', 980, false],
            ['ko-kasasu', 'コーカサスオオカブト', 'rhinoceros-beetle', 'insects', 4, '三本角を持つ大型種。', '東南アジア産。気性が荒く力が強いため単独飼育が基本。', '迫力ではヘラクレスに引けを取りません。', 9800, true],
            ['miyama', 'ミヤマクワガタ', 'stag-beetle', 'insects', 3, '頭部の張り出しが特徴の国産クワガタ。', '低温を好むため夏場は涼しい場所で管理する。', '日本のクワガタのなかでは一番好きです。', 2400, false],
            ['neputyu-nn', 'ネプチューンオオカブト', 'rhinoceros-beetle', 'insects', 5, '黒い体に4本角を持つ大型カブト。', '南米産。ヘラクレスに近い飼育方法で育てられる。', '漆黒の体色が格好いいです。', 18000, true],
            ['niziirokuwa', 'ニジイロクワガタ', 'stag-beetle', 'insects', 5, '金属光沢の美しいクワガタ。', 'オーストラリア産。温度変化に比較的強く飼育しやすい。', '光の当たり方で色が変わります。写真では伝わりません。', 4800, true],
            ['ookuwagata', 'オオクワガタ', 'stag-beetle', 'insects', 5, '長寿で人気の大型クワガタ。', '成虫の寿命は2〜3年と長い。菌糸ビンで育てると大型化しやすい。', '飼育も繁殖もしやすく、長く付き合える種です。', 12000, true],
            ['parawankuwa', 'パラワンオオヒラタクワガタ', 'stag-beetle', 'insects', 5, '世界最大級のヒラタクワガタ。', 'フィリピン・パラワン島産。挟む力が非常に強いので取り扱い注意。', '太さと力強さが魅力です。', 15000, true],
        ];

        return array_map(static fn (array $row) => [
            'slug'        => $row[0],
            'name'        => $row[1],
            'category'    => $row[2],
            'dir'         => $row[3],
            'recommends'  => $row[4],
            'short'       => $row[5],
            'description' => $row[6],
            'long'        => $row[7],
            'price'       => $row[8],
            'identified'  => $row[9],
            'files'       => self::filesFor($row[0]),
        ], $rows);
    }

    /**
     * 種族の画像ファイル名3枚。
     * ansuriumu-03 と utubokadura-03 だけ実ファイルの拡張子が大文字。
     *
     * @return list<string>
     */
    public static function filesFor(string $slug): array
    {
        $uppercaseThird = ['ansuriumu', 'utubokadura'];
        $thirdExtension = in_array($slug, $uppercaseThird, true) ? 'JPG' : 'jpg';

        return [
            sprintf('%s-01.jpg', $slug),
            sprintf('%s-02.jpg', $slug),
            sprintf('%s-03.%s', $slug, $thirdExtension),
        ];
    }

    /** images.path に入れる値を組み立てる */
    public static function path(string $dir, string $file): string
    {
        return sprintf('%s/%s/%s', self::IMAGE_ROOT, $dir, $file);
    }

    /**
     * 最上位カテゴリごとの成長段階。[名称, 並び順, 最終段階に対する価格比(%)]
     *
     * @return array<string, list<array{0:string, 1:int, 2:int}>>
     */
    public static function growthStages(): array
    {
        return [
            'fish'    => [['卵', 1, 5], ['稚魚', 2, 15], ['若魚', 3, 45], ['成魚', 4, 100]],
            'plant'   => [['種子', 1, 5], ['実生苗', 2, 20], ['幼株', 3, 50], ['成株', 4, 100]],
            'reptile' => [['卵', 1, 30], ['ベビー', 2, 55], ['ヤング', 3, 75], ['アダルト', 4, 100]],
            'insect'  => [['卵', 1, 5], ['幼虫', 2, 25], ['蛹', 3, 55], ['成虫', 4, 100]],
        ];
    }

    /** 下位カテゴリから最上位カテゴリの key を引く */
    public static function rootOf(string $subCategorySlug): string
    {
        return self::subCategories()[$subCategorySlug]['parent'];
    }
}
