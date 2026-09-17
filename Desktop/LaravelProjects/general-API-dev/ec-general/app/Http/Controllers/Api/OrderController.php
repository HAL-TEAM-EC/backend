<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 注文の参照。
 *
 * 会員機能が無いため、注文の特定は order_number で行う。
 * 会員の注文は X-User-Id の一致を、ゲスト注文は郵便番号の一致を確認する。
 * これは認証基盤が入るまでの暫定措置で、本来は認証済み利用者に紐付けて引く。
 */
class OrderController extends ApiController
{
    /** 自分の注文履歴。利用者IDが無い場合は引けない */
    public function index(Request $request)
    {
        $userId = $this->userId($request);

        if ($userId === null) {
            abort(Response::HTTP_UNAUTHORIZED, '注文履歴の閲覧には利用者IDが必要です。');
        }

        $orders = Order::query()
            ->forUser($userId)
            ->with('items')
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    /** 注文照会。?postal_code= はゲスト注文の本人確認に使う */
    public function show(Request $request, string $orderNumber)
    {
        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->with('items')
            ->firstOrFail();

        $this->assertViewable($request, $order);

        return new OrderResource($order);
    }

    private function assertViewable(Request $request, Order $order): void
    {
        // 会員注文は利用者IDの一致で判定する
        if ($order->user_id !== null) {
            if ($order->user_id !== $this->userId($request)) {
                abort(Response::HTTP_FORBIDDEN, 'この注文は参照できません。');
            }

            return;
        }

        // ゲスト注文は注文番号だけでは開かせない
        if ((string) $request->query('postal_code') !== $order->shipping_postal_code) {
            abort(Response::HTTP_FORBIDDEN, '注文番号と郵便番号の組み合わせが一致しません。');
        }
    }
}
