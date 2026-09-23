<?php

namespace App\Constants;

/**
 * creatures.grade / carts.grade の値。
 *
 * DB の enum 型ではなく string カラム + この定数クラスで管理する。
 * 値を増やすときはここに1行足すだけでよく、マイグレーションは不要。
 *
 * grade は NOT NULL。carts.grade と creatures.grade を突き合わせて個体を解決するため、
 * NULL が入ると SQL の NULL = NULL が真にならず照合が永久にマッチしない。
 * 通常個体には必ず self::STANDARD を入れること。
 */
final class CreatureGrade
{
    public const STANDARD = 'standard';
    public const LARGE    = 'large';
    public const PREMIUM  = 'premium';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::STANDARD, self::LARGE, self::PREMIUM];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::all(), true);
    }

    /** @return array<string, string> 画面表示用のラベル */
    public static function labels(): array
    {
        return [
            self::STANDARD => '標準',
            self::LARGE    => '大型',
            self::PREMIUM  => '特選',
        ];
    }
}
