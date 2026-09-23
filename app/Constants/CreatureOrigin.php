<?php

namespace App\Constants;

/** creatures.origin の値。生まれ・仕入先の区分。 */
final class CreatureOrigin
{
    public const PURCHASED     = 'purchased';
    public const BRED_IN_HOUSE = 'bred_in_house';
    public const OTHER         = 'other';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::PURCHASED, self::BRED_IN_HOUSE, self::OTHER];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::all(), true);
    }
}
