<?php

namespace App\Exceptions;

/**
 * カートに入っている商品が、注文確定時点で取り扱えなくなっていた。
 * 論理削除された（取扱終了になった）ケースなど。
 */
class ProductUnavailableException extends DomainException
{
    public function __construct(public readonly int $productId)
    {
        parent::__construct(sprintf('商品ID %d は現在取り扱っていません。', $productId));
    }
}
