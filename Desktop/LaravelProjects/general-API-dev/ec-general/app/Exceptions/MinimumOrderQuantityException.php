<?php

namespace App\Exceptions;

/** 注文数が商品の最小注文数(moq_number)に達していない。 */
class MinimumOrderQuantityException extends DomainException
{
    public function __construct(
        public readonly int $productId,
        public readonly int $requested,
        public readonly int $minimum,
    ) {
        parent::__construct(sprintf(
            '最小注文数を下回っています。商品ID %d / 注文数 %d / 最小注文数 %d',
            $productId,
            $requested,
            $minimum,
        ));
    }
}
