<?php

namespace App\Constants;

/**
 * orders.status の値。
 * orders は論理削除を持たない。キャンセルは status = CANCELLED で表現する。
 */
final class OrderStatus
{
    public const PENDING   = 'pending';
    public const PAID      = 'paid';
    public const PREPARING = 'preparing';
    public const SHIPPED   = 'shipped';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::PENDING, self::PAID, self::PREPARING, self::SHIPPED, self::DELIVERED, self::CANCELLED];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::all(), true);
    }
}
