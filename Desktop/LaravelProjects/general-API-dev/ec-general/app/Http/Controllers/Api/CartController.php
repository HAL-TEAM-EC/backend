<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\CartStoreRequest;
use App\Http\Requests\CartUpdateRequest;
use App\Http\Resources\CartResource;
use App\Models\Cart;
use App\Services\CartService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * カート。
 *
 * 利用者は X-User-Id ヘッダ（外部認証APIのID）で識別する。
 * 在庫の引き当てはここでは行わない。カート投入時点では在庫を押さえず、
 * 注文確定時にロックを取って確定させる方針のため、
 * 表示時点の在庫はあくまで参考値になる（alerts で注意を返す）。
 */
class CartController extends ApiController
{
    public function __construct(private readonly CartService $carts)
    {
    }

    /** カートの中身。行ごとの在庫・価格・注意表示付き */
    public function index(Request $request)
    {
        $rows = $this->carts->review($this->userId($request));

        return CartResource::collection($rows)->additional([
            'meta' => $this->carts->summarise($rows, $request->query('prefecture')),
        ]);
    }

    /** カートに入れる。同条件の行があれば数量を合算する */
    public function store(CartStoreRequest $request)
    {
        $this->carts->add(
            userId: $this->userId($request),
            productId: $request->integer('product_id'),
            grade: $request->grade(),
            creatureId: $request->input('creature_id') === null ? null : $request->integer('creature_id'),
            quantity: $request->quantity(),
        );

        return $this->index($request)->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /** 数量変更。0 を指定すると行を削除する */
    public function update(CartUpdateRequest $request, Cart $cart)
    {
        $this->assertOwnedBy($request, $cart);

        $this->carts->updateQuantity($cart->id, $request->integer('quantity'));

        return $this->index($request);
    }

    public function destroy(Request $request, Cart $cart)
    {
        $this->assertOwnedBy($request, $cart);

        $this->carts->remove($cart->id);

        return $this->index($request);
    }

    /** カートを空にする */
    public function clear(Request $request)
    {
        $this->carts->clear($this->userId($request));

        return response()->noContent();
    }

    /** 重複行の統合。ギャップロックが効かない環境向けの保険 */
    public function merge(Request $request)
    {
        $this->carts->mergeDuplicates($this->userId($request));

        return $this->index($request);
    }

    /**
     * 他人のカート行を操作させない。
     *
     * 認証が別サーバーにあるため、ここで見られるのは「同じ利用者IDか」だけ。
     * 本来の権限判定は認証基盤が入った時点でミドルウェアに寄せること。
     */
    private function assertOwnedBy(Request $request, Cart $cart): void
    {
        if ($cart->user_id !== $this->userId($request)) {
            abort(Response::HTTP_FORBIDDEN, 'このカート行は操作できません。');
        }
    }
}
