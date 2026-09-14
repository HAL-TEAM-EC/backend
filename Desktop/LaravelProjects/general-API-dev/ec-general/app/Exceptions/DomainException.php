<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * 業務ルール違反を表す基底例外。
 * QueryException のような生のDB例外をそのままコントローラまで上げると
 * 利用者に意味の分からない 500 が返るので、必ずこの系統に変換して投げる。
 */
abstract class DomainException extends RuntimeException
{
}
