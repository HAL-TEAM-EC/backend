<?php

namespace App\Constants;

/**
 * creatures.gender の値。
 * 販売時に区別するまでは NULL のままにする。NULL は「未判別」であって不正値ではない。
 */
final class CreatureGender
{
    public const MALE    = 'male';
    public const FEMALE  = 'female';
    public const UNKNOWN = 'unknown';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::MALE, self::FEMALE, self::UNKNOWN];
    }

    public static function isValid(?string $value): bool
    {
        return $value === null || in_array($value, self::all(), true);
    }
}
