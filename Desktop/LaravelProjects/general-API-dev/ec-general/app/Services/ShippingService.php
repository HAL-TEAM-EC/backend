<?php

namespace App\Services;

/**
 * 送料の算出。
 *
 * 生体の配送なので離島・遠隔地は加算する、という程度の暫定ルール。
 * 料金表が決まったらここだけ差し替えれば済むように、注文処理からは分離してある。
 */
class ShippingService
{
    /** 基本送料（円・税込） */
    public const BASE_FEE = 880;

    /** この金額以上で送料無料（円・税込） */
    public const FREE_THRESHOLD = 10000;

    /** 遠隔地の加算額（円・税込） */
    public const REMOTE_SURCHARGE = 550;

    /** @var list<string> 加算対象の都道府県 */
    private const REMOTE_PREFECTURES = ['北海道', '沖縄県'];

    public function feeFor(int $subtotal, ?string $prefecture = null): int
    {
        if ($subtotal >= self::FREE_THRESHOLD) {
            return 0;
        }

        $fee = self::BASE_FEE;

        if ($prefecture !== null && in_array($prefecture, self::REMOTE_PREFECTURES, true)) {
            $fee += self::REMOTE_SURCHARGE;
        }

        return $fee;
    }

    /** 送料無料まであといくらか。0 なら無料 */
    public function remainingForFreeShipping(int $subtotal): int
    {
        return max(0, self::FREE_THRESHOLD - $subtotal);
    }
}
