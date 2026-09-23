<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\CheckoutRequest;
use App\Http\Resources\OrderResource;
use App\Services\CartService;
use App\Services\OrderService;
use App\Services\ShippingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 注文確定。
 *
 * 会員情報を持たないため、配送先は毎回入力してもらう。
 * 在庫の確定はここだけで行われる。OrderService が
 * トランザクション＋悲観ロック（id 昇順）で引き当てるため、
 * 在庫不足などの失敗はすべてロールバックされる。
 */
class CheckoutController extends ApiController
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly CartService $carts,
        private readonly ShippingService $shipping,
    ) {
    }

    /**
     * 注文前の確認。カートの内容・送料込みの合計・注意表示を返す。
     * ここは在庫をロックしないので、確定できることを保証するものではない。
     */
    public function preview(Request $request)
    {
        $rows    = $this->carts->review($this->userId($request));
        $summary = $this->carts->summarise($rows, $request->query('prefecture'));

        return response()->json([
            'data' => [
                'items'   => $rows->map(fn ($row) => [
                    'cart_id'      => $row->id,
                    'product_id'   => $row->product_id,
                    'product_name' => $row->product?->name,
                    'grade'        => $row->grade,
                    'quantity'     => $row->quantity,
                    'unit_price'   => $row->unit_price,
                    'subtotal'     => $row->unit_price === null ? null : $row->unit_price * $row->quantity,
                    'alerts'       => $row->alerts ?? [],
                ])->values(),
                'amount'  => $summary,
                'shipping' => [
                    'free_threshold'          => ShippingService::FREE_THRESHOLD,
                    'remaining_for_free'      => $this->shipping->remainingForFreeShipping($summary['subtotal']),
                ],
            ],
        ]);
    }

    /** 注文を確定する */
    public function store(CheckoutRequest $request)
    {
        $order = $this->orders->place(
            userId: $this->userId($request),
            shipping: $request->shippingAttributes(),
            paymentMethod: $request->string('payment_method')->value(),
        );

        return (new OrderResource($order->load('items')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
