<?php

namespace App\Constants;

/**
 * creatures.status の値。個体の健康状態を表す。
 *
 * 在庫判定に status は使わない。在庫は is_sellable 一本に集約されている。
 * status を変えたら is_sellable も合わせて更新する必要があるが、
 * その整合は StockService の単一メソッドが担保する。
 */
final class CreatureStatus
{
    public const HEALTHY    = 'healthy';
    public const SICK       = 'sick';
    public const DEAD       = 'dead';
    public const QUARANTINE = 'quarantine';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::HEALTHY, self::SICK, self::DEAD, self::QUARANTINE];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::all(), true);
    }

    /** 販売可能な状態にしてよい status かどうか */
    public static function canBeSellable(string $value): bool
    {
        return $value === self::HEALTHY;
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::HEALTHY    => '健康',
            self::SICK       => '要治療',
            self::DEAD       => '死亡',
            self::QUARANTINE => '隔離中',
        ];
    }
}
