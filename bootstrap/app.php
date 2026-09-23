<?php

use App\Exceptions\CreatureUnavailableException;
use App\Exceptions\DomainException;
use App\Exceptions\DuplicateProductException;
use App\Exceptions\EmptyCartException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidSplitException;
use App\Exceptions\MinimumOrderQuantityException;
use App\Exceptions\ProductUnavailableException;
use App\Http\Middleware\IdentifyUser;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // 認証基盤が別サーバーにあるため、利用者IDの取り出しだけを行う
        $middleware->api(prepend: [
            IdentifyUser::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /**
         * 業務例外を JSON に変換する。
         *
         * 在庫不足や最小注文数割れは「想定内の失敗」であって障害ではない。
         * 500 で返すと利用者にもログにも意味が伝わらないので、
         * 意味のあるステータスコードと、機械判定できる code を付けて返す。
         */
        $exceptions->render(function (DomainException $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }

            $status = match (true) {
                $e instanceof InsufficientStockException     => HttpStatus::HTTP_CONFLICT,
                $e instanceof CreatureUnavailableException   => HttpStatus::HTTP_CONFLICT,
                $e instanceof ProductUnavailableException    => HttpStatus::HTTP_CONFLICT,
                $e instanceof DuplicateProductException      => HttpStatus::HTTP_CONFLICT,
                $e instanceof MinimumOrderQuantityException  => HttpStatus::HTTP_UNPROCESSABLE_ENTITY,
                $e instanceof EmptyCartException             => HttpStatus::HTTP_UNPROCESSABLE_ENTITY,
                $e instanceof InvalidSplitException          => HttpStatus::HTTP_UNPROCESSABLE_ENTITY,
                default                                      => HttpStatus::HTTP_BAD_REQUEST,
            };

            $payload = [
                'message' => $e->getMessage(),
                'code'    => class_basename($e),
            ];

            // 画面が「あと何個なら買えるか」を出せるよう、判断材料も返す
            if ($e instanceof InsufficientStockException) {
                $payload['detail'] = [
                    'product_id' => $e->productId,
                    'grade'      => $e->grade,
                    'requested'  => $e->requested,
                    'available'  => $e->available,
                ];
            }

            if ($e instanceof MinimumOrderQuantityException) {
                $payload['detail'] = [
                    'product_id' => $e->productId,
                    'requested'  => $e->requested,
                    'minimum'    => $e->minimum,
                ];
            }

            if ($e instanceof CreatureUnavailableException) {
                $payload['detail'] = ['creature_id' => $e->creatureId];
            }

            return response()->json($payload, $status);
        });
    })->create();
