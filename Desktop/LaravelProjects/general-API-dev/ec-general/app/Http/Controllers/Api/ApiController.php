<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\IdentifyUser;
use App\Services\CatalogService;
use Illuminate\Http\Request;

/**
 * 店頭向けAPIの共通処理。
 *
 * 管理者機能（商品登録など）は今回の対象外。参照と購入のみを扱う。
 */
abstract class ApiController extends Controller
{
    /** ページあたりの件数。指定が無ければこれを使う */
    protected const PER_PAGE = CatalogService::PER_PAGE;

    /**
     * 外部の認証APIサーバーが持つ利用者ID。
     * 未ログインなら null（ゲスト）。IdentifyUser ミドルウェアが載せている。
     */
    protected function userId(Request $request): ?int
    {
        return $request->attributes->get(IdentifyUser::ATTRIBUTE);
    }

    /** 1ページあたりの件数。上限を設けて過大なリクエストを防ぐ */
    protected function perPage(Request $request): int
    {
        $perPage = (int) $request->integer('per_page', self::PER_PAGE);

        return max(1, min($perPage, 100));
    }

    /** 並び順。未知の値は既定に落とす */
    protected function sort(Request $request, string $default = CatalogService::SORT_RECOMMENDED): string
    {
        $sort = (string) $request->query('sort', $default);

        return in_array($sort, CatalogService::sortOptions(), true) ? $sort : $default;
    }
}
