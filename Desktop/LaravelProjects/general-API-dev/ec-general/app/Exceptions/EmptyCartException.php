<?php

namespace App\Exceptions;

/** カートが空の状態で注文確定が呼ばれた。 */
class EmptyCartException extends DomainException
{
}
