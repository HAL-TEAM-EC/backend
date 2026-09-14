<?php

namespace App\Exceptions;

/**
 * 分割の指定が不正。
 * 親子関係にあるレコードの quantity 総量は常に一定でなければならないので、
 * 分割数量の合計が親の quantity と一致しない場合はここで弾く。
 */
class InvalidSplitException extends DomainException
{
}
