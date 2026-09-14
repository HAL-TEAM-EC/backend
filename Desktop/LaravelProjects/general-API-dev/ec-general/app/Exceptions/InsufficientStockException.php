<?php

namespace App\Exceptions;

/** 在庫が注文数に満たない。引き当てを行わない方針のため、注文確定時にのみ発生する。 */
class InsufficientStockException extends DomainException
{
    public function __construct(
        public readonly int $productId,
        public readonly string $grade,
        public readonly int $requested,
        public readonly int $available,
    ) {
        parent::__construct(sprintf(
            '在庫が不足しています。商品ID %d / グレード %s / 注文数 %d / 在庫 %d',
            $productId,
            $grade,
            $requested,
            $available,
        ));
    }
}
