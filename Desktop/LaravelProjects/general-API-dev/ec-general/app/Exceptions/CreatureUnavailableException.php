<?php

namespace App\Exceptions;

/**
 * 名指しで選ばれた個体が、ロック取得後の再確認で販売不可になっていた。
 * 他の注文が先に確定した、死亡した、販売停止にされた、などのケース。
 */
class CreatureUnavailableException extends DomainException
{
    public function __construct(public readonly int $creatureId, string $reason)
    {
        parent::__construct(sprintf('個体ID %d は購入できません（%s）', $creatureId, $reason));
    }
}
