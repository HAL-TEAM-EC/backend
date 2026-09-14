<?php

namespace App\Constants;

/** orders.payment_method の値。 */
final class PaymentMethod
{
    public const CREDIT_CARD   = 'credit_card';
    public const BANK_TRANSFER = 'bank_transfer';
    public const COD           = 'cod';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::CREDIT_CARD, self::BANK_TRANSFER, self::COD];
    }

    public static function isValid(string $value): bool
    {
        return in_array($value, self::all(), true);
    }
}
