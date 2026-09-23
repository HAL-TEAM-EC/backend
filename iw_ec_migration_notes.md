# iw_ec マイグレーション補足メモ

ER図（iw_ec.dio）に書かれていない「型・NULL可否・デフォルト・インデックス・FK挙動」を補う。
図が正、このメモが補足。両者が食い違ったら図を直す。

---

## 0. 全体方針

| 項目 | 決定 |
|---|---|
| タイムスタンプ | **全テーブルに `$table->timestamps()`** |
| 論理削除 | 図に `deleted_at` があるテーブルのみ `softDeletes()` |
| 金額の型 | **`integer`（円単位）**。小数は使わない |
| 文字コード | `utf8mb4` / `utf8mb4_unicode_ci` |
| FK の onDelete | 原則 **`restrict`**（論理削除運用のため物理削除させない） |
| enum 系 | **`string` カラム＋アプリ側の定数クラス**で管理。DBの `enum` 型は使わない |
| 水色カラム | マイグレーションに**含めない**（`batch_id` / `breeding_id` / `service_id` / `user_address_id`）。例外は `user_id`（下記） |
| 水色テーブル | 作らない（`breedings` / `measurements`） |

### enum を string にする理由
「あとで自分で変更する」方針なので、DBの `enum` 型だと値の追加・変更のたびにマイグレーションが必要になる。
`string` + アプリ定数なら定数クラスの1行追加で済む。
DB制約で縛りたくなったら後から `enum` に変換するのは容易（逆は面倒）。

### user_id の扱い
認証は別APIサーバー側にあり、このDBに `users` テーブルは存在しない。
`orders.user_id` / `carts.user_id` は **`unsignedBigInteger` の nullable、FK制約なし**で確保する。
外部システムのIDを保持するだけなので、`foreign()` を張らないこと（張ると参照先がなくてマイグレーションが落ちる）。

---

## 1. マイグレーション作成順

FK の依存関係順。この順に作れば外部キーが解決できる。

```
1. categories
2. species
3. products
4. creatures
5. set_sales
6. tags
7. product_tags
8. images
9. orders
10. order_items
11. carts
```

自己参照FK（`categories.parent_id` / `creatures.parent_id`）は、同一マイグレーション内で `create` した直後に張って問題ない。

---

## 2. テーブル定義

### categories

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| parent_id | unsignedBigInteger | ○ | null | 自己参照FK → categories.id |
| name | string(100) | × | – | |
| description | text | ○ | null | |
| slug | string(100) | × | – | URL表示用 |
| sort_order | integer | × | 0 | |
| major_species | json | ○ | null | 代表種の配列 |
| deleted_at | timestamp | ○ | null | softDeletes |
| created_at / updated_at | timestamp | – | – | timestamps |

- `UNIQUE (slug, deleted_at)`
- `INDEX (parent_id)`
- FK: `parent_id` → `categories.id` / onDelete **restrict**

---

### species

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| name | string(100) | × | – | |
| category_id | unsignedBigInteger | × | – | FK → categories.id |
| short_comment | string(255) | ○ | null | 一覧表示用の短文 |
| description | text | ○ | null | 生態等の詳細 |
| **recommends** | unsignedTinyInteger | ○ | null | おすすめ度1〜5。**図の `recomends` は綴りミス。`recommends` で作ること** |
| long_comment | text | ○ | null | スタッフコメント |
| deleted_at | timestamp | ○ | null | softDeletes |
| created_at / updated_at | timestamp | – | – | |

- `INDEX (category_id)`
- FK: `category_id` → `categories.id` / restrict

---

### products

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| species_id | unsignedBigInteger | **○** | null | セット商品用にNULL許容 |
| growth_stage_name | string(50) | × | – | 「卵」「稚魚」等 |
| growth_stage_order | unsignedSmallInteger | × | – | 成長段階の並び順 |
| name | string(255) | × | – | ユーザー表示名 |
| description | text | ○ | null | |
| admin_note | text | ○ | null | 管理用 |
| base_price | unsignedInteger | × | – | 円 |
| moq_number | unsignedInteger | × | 1 | 最小注文数 |
| deleted_at | timestamp | ○ | null | softDeletes |
| created_at / updated_at | timestamp | – | – | |

- `UNIQUE (species_id, growth_stage_name, deleted_at)`
- `INDEX (species_id)`
- FK: `species_id` → `species.id` / restrict

> **注意：species_id を NULL 許容にした副作用**
> MySQL は UNIQUE 制約中の NULL を互いに別物として扱う。
> そのため `species_id = NULL` の商品（セット商品）は、同じ `growth_stage_name` でも重複登録できてしまう。
> セット商品の重複はアプリ側でチェックすること。

---

### creatures

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| parent_id | unsignedBigInteger | ○ | null | 自己参照FK。分割元。NULLは仕入・繁殖の起点 |
| product_id | unsignedBigInteger | × | – | FK → products.id |
| quantity | unsignedInteger | × | – | 0 も有効値（履歴レコード） |
| **grade** | string(30) | **×** | `'standard'` | **NULL不可。詳細は下記** |
| price_adjustment | **integer（符号付き）** | × | 0 | **値引きがあるので unsigned 不可** |
| status | string(20) | × | `'healthy'` | 仮値は下記 |
| origin | string(20) | × | `'purchased'` | 仮値は下記 |
| gender | string(10) | ○ | null | 販売時に区別するまでNULL |
| comment | text | ○ | null | |
| is_sold | boolean | × | **false** | |
| is_sellable | boolean | × | **false** | 明示的に販売可にする運用（誤販売防止） |
| deleted_at | timestamp | ○ | null | softDeletes |
| created_at / updated_at | timestamp | – | – | **分割順序の担保に必須** |

- `INDEX (product_id, grade, is_sellable)` ← 在庫算出クエリが常に叩く。最重要
- `INDEX (parent_id)`
- FK: `product_id` → `products.id` / restrict
- FK: `parent_id` → `creatures.id` / restrict
- **UNIQUE は張らない**。マージしない方針のため、同一 `(product_id, grade)` のレコードが複数存在するのが正常

#### grade を NULL 不可にする理由（重要）

`carts.grade` と `creatures.grade` を突き合わせて creature を解決する設計になっている。
SQL では `NULL = NULL` が真にならないため、**grade が NULL だと照合が永久にマッチしない**。
必ず `NOT NULL` にして、通常個体にはアプリ側で `'standard'` を入れること。
「grade を指定しない」という状態は作らない。

#### 仮の値（後で変更する前提）

```
status  : 'healthy' | 'sick' | 'dead' | 'quarantine'
origin  : 'purchased' | 'bred_in_house' | 'other'
gender  : 'male' | 'female' | 'unknown'  （未判別は NULL）
grade   : 'standard' | 'large' | 'premium'
```

---

### set_sales

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| product_id | unsignedBigInteger | × | – | セット親。FK → products.id |
| set_product_id | unsignedBigInteger | × | – | セット構成要素。FK → products.id |
| quantity | unsignedInteger | × | 1 | セットに含まれる個数 |
| deleted_at | timestamp | ○ | null | softDeletes |
| created_at / updated_at | timestamp | – | – | |

- `UNIQUE (product_id, set_product_id, deleted_at)`
- `INDEX (set_product_id)`
- FK: 両方 → `products.id` / restrict
- **アプリ側で `product_id != set_product_id` を検証**（自分自身をセットに含める循環の防止）

---

### tags

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| name | string(50) | × | – | |
| color_code | string(7) | × | `'#000000'` | `#RRGGBB` 形式 |
| slug | string(50) | × | – | |
| created_at / updated_at | timestamp | – | – | |

- `UNIQUE (slug)` ← このテーブルは `deleted_at` を持たないので単独UNIQUEでよい
- 論理削除なし（図の通り）

---

### product_tags

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| product_id | unsignedBigInteger | × | – | FK → products.id |
| tag_id | unsignedBigInteger | × | – | FK → tags.id |
| created_at / updated_at | timestamp | – | – | |

- **`id` カラムは作らない**。`PRIMARY KEY (product_id, tag_id)` の複合主キー
- `INDEX (tag_id)`（複合主キーの左端が product_id なので、tag からの逆引き用に別途必要）
- FK: 両方 cascade でもよいが、統一して restrict

---

### images

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| imageable_type | string(255) | × | – | モデルクラス名 |
| imageable_id | unsignedBigInteger | × | – | |
| path | string(512) | × | – | 外部ストレージのパス |
| sort_order | integer | × | 0 | |
| is_primary | boolean | × | false | |
| alt | string(255) | ○ | null | |
| created_at / updated_at | timestamp | – | – | |

- `INDEX (imageable_type, imageable_id)`（Laravel の `morphs()` が自動で張る）
- **FK制約は張らない**（ポリモーフィックのため不可能）
- 同一 imageable に `is_primary = true` が複数入らないよう**アプリ側で担保**
- 論理削除なし。products 削除時の画像削除は「画像も削除しますか？」の確認UIで対応

---

### orders

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| order_number | string(30) | × | – | |
| user_id | unsignedBigInteger | ○ | null | **FK制約を張らない**（外部認証サーバー） |
| payment_method | string(20) | × | – | 仮値: `'credit_card'` / `'bank_transfer'` / `'cod'` |
| order_date | datetime | × | – | 下記の注意参照 |
| status | string(20) | × | `'pending'` | 仮値: `'pending'` / `'paid'` / `'preparing'` / `'shipped'` / `'delivered'` / `'cancelled'` |
| subtotal | unsignedInteger | × | – | 円 |
| shipping_fee | unsignedInteger | × | 0 | 円 |
| total_price | unsignedInteger | × | – | 円 |
| shipping_name | string(100) | × | – | |
| shipping_name_kana | string(100) | ○ | null | |
| shipping_postal_code | string(8) | × | – | ハイフン有無を統一すること |
| shipping_prefecture | string(10) | × | – | |
| shipping_city | string(100) | × | – | |
| shipping_address_line1 | string(255) | × | – | |
| shipping_address_line2 | string(255) | ○ | null | |
| shipping_phone | string(20) | × | – | |
| note | text | ○ | null | |
| created_at / updated_at | timestamp | – | – | |

- `UNIQUE (order_number)`
- `INDEX (user_id)`
- `INDEX (status)`
- 論理削除なし。キャンセルは `status = 'cancelled'` で表現する

> **注意：order_date と created_at が重複している**
> タイムスタンプを全テーブルに入れたことで、`order_date` は `created_at` とほぼ同義になった。
> 「カート投入日時」と「注文確定日時」を区別する必要がないなら、`order_date` は削って `created_at` に一本化してよい。
> 残すなら「order_date = 注文確定日時、created_at = レコード作成日時」と役割を注記に書くこと。

---

### order_items

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| order_id | unsignedBigInteger | × | – | FK → orders.id |
| product_id | unsignedBigInteger | × | – | FK → products.id |
| creature_id | unsignedBigInteger | × | – | FK → creatures.id。**販売後に分割されたレコード**を指す |
| product_name | string(255) | × | – | 購入時点のスナップショット |
| attributes | json | ○ | null | 購入時点の個体特徴スナップショット |
| quantity | unsignedInteger | × | – | |
| purchase_unit_price | unsignedInteger | × | – | 円。`base_price + price_adjustment` の確定値 |
| purchase_subtotal | unsignedInteger | × | – | 円。`purchase_unit_price × quantity` |
| created_at / updated_at | timestamp | – | – | |

- `INDEX (order_id)`
- `INDEX (creature_id)`
- `INDEX (product_id)`
- FK: すべて restrict
- 論理削除なし（orders に合わせる）

> 1つのカート行が複数の creature にまたがる場合、order_items は複数行に分割される。
> `order_id` が同じで `product_id` と `grade` 相当が同じ行が並ぶのは正常な状態。

---

### carts

| カラム | 型 | NULL | デフォルト | 備考 |
|---|---|---|---|---|
| id | bigIncrements | – | – | |
| user_id | unsignedBigInteger | ○ | null | **FK制約を張らない**（外部認証サーバー） |
| product_id | unsignedBigInteger | × | – | FK → products.id |
| grade | string(30) | **×** | `'standard'` | creatures.grade と同じ型・同じ値域にすること |
| creature_id | unsignedBigInteger | **○** | null | **識別個体を名指しで選んだ時のみ入る** |
| quantity | unsignedInteger | × | 1 | |
| created_at / updated_at | timestamp | – | – | 放棄カートの掃除に使う |

- `INDEX (user_id)`
- `INDEX (product_id, grade)`
- FK: `product_id` → `products.id` / restrict
- FK: `creature_id` → `creatures.id` / restrict
- UNIQUE は張らない（`creature_id` が NULL 可のため、MySQL では重複防止に機能しない）。同一行の統合はアプリ側で処理

#### creature_id が NULL になる条件

| ケース | creature_id |
|---|---|
| `quantity ≧ 2` の個体群から「何匹買う」 | **NULL**。注文確定時に `(product_id, grade)` から優先順位で解決 |
| `quantity = 1` の識別個体を名指しで選択 | その creature の id を格納 |

`grade` は**どちらのケースでも必ず入れる**。creature_id が入っている場合も、
その creature が売れてしまった時の代替候補探索に使う。

---

## 3. 書き方が迷いやすい箇所

### 論理削除を含む複合UNIQUE

MySQL は UNIQUE 中の NULL を別物として扱うため、これで「生存レコード同士だけ衝突」が実現できる。

```php
$table->unique(['species_id', 'growth_stage_name', 'deleted_at']);
```

`deleted_at` が NULL（生存中）の行同士のみ重複チェックが効き、削除済みの行は何行あっても衝突しない。

### 自己参照FK

同じマイグレーション内で問題なく張れる。

```php
Schema::create('creatures', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('parent_id')->nullable();
    // ... 他のカラム
    $table->foreign('parent_id')->references('id')->on('creatures')->restrictOnDelete();
});
```

### 符号付き integer

`price_adjustment` は `unsignedInteger()` ではなく `integer()` を使う。値引き（負値）が入る。

```php
$table->integer('price_adjustment')->default(0);
```

### FK制約を張らない外部ID

```php
$table->unsignedBigInteger('user_id')->nullable();
$table->index('user_id');
// foreign() は書かない
```

### 複合主キーの中間テーブル

```php
Schema::create('product_tags', function (Blueprint $table) {
    $table->unsignedBigInteger('product_id');
    $table->unsignedBigInteger('tag_id');
    $table->timestamps();
    $table->primary(['product_id', 'tag_id']);
    $table->index('tag_id');
});
```

Eloquent 側では `$incrementing = false` の設定が必要。Pivot として使うなら `belongsToMany` で問題ない。

---

## 4. 在庫算出の定義（実装時の唯一の正）

```sql
SELECT product_id, grade, SUM(quantity) AS stock
FROM creatures
WHERE is_sellable = true
  AND deleted_at IS NULL
GROUP BY product_id, grade
```

- `quantity = 0` の履歴レコード、売却済み、死亡、繁殖用の非売個体は、すべて `is_sellable = false` で除外される
- 条件を増やさないこと。`is_sellable` に集約したのがこの設計の要点
- **MOQ判定はこの GROUP BY 後の合算値に対して行う**。レコードが 6+4 に分割されている状態を「在庫不足」と誤判定しないこと

### is_sold / is_sellable の更新責任者

**これらを書き換えてよいのは在庫サービスの単一メソッドのみ。**
コントローラや Observer から直接 UPDATE しないこと。4つの状態（`quantity` / `status` / `is_sold` / `is_sellable`）が食い違うと在庫が壊れる。

---

### ④ 図の綴りミス

- `species.recomends` → `recommends`
- 注記の `stasus` → `status`
- 注記の `minimun order quantity` → `minimum`
