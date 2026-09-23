<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 利用者を特定する。
 *
 * 認証は別のAPIサーバーが持っており、このアプリに users テーブルも User モデルも無い。
 * そのため「外部システムの利用者ID」を X-User-Id ヘッダ（無ければ user_id パラメータ）
 * から受け取り、リクエスト属性に載せるだけにしている。
 *
 * 認証基盤が入ったら、このミドルウェアをトークン検証に差し替えれば
 * コントローラ側は変更しなくて済む。
 */
class IdentifyUser
{
    public const ATTRIBUTE = 'ec_user_id';

    public function handle(Request $request, Closure $next): Response
    {
        $raw = $request->header('X-User-Id') ?? $request->input('user_id');

        $userId = (is_numeric($raw) && (int) $raw > 0) ? (int) $raw : null;

        $request->attributes->set(self::ATTRIBUTE, $userId);

        return $next($request);
    }
}
