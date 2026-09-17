<?php

namespace App\Support;

/**
 * 税の計算。
 *
 * products.base_price は税込で保持しているため、税額は「内税」として逆算する。
 * 表示に使う税抜価格もここから出す。金額はすべて円単位の integer。
 */
final class Tax
{
    /** 税率(%) */
    public const RATE_PERCENT = 10;

    /** 税込金額に含まれる税額 */
    public static function includedIn(int $taxIncludedAmount): int
    {
        return intdiv($taxIncludedAmount * self::RATE_PERCENT, 100 + self::RATE_PERCENT);
    }

    /** 税込金額から税抜金額を求める */
    public static function excluding(int $taxIncludedAmount): int
    {
        return $taxIncludedAmount - self::includedIn($taxIncludedAmount);
    }
}
