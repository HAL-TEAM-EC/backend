<?php

namespace App\Exceptions;

/**
 * UNIQUE (species_id, growth_stage_name, deleted_at) に抵触する。
 * 論理削除済み商品を復元しようとしたときに、同じ種族・同じ成長段階の
 * 生存レコードが既にある場合に発生する。
 */
class DuplicateProductException extends DomainException
{
}
