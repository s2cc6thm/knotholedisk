<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Actions;

use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;

final class CardsActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch($this->ctx->request->queryString('act'));
    }

    public function dispatch(string $action): Response
    {
        return $action === 'redeem_card'
            ? $this->redeemCard()
            : Response::jsonError('未知操作', ApiCode::NO_ACTION->value);
    }

    private function redeemCard(): Response
    {
        if (!$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('CSRF TOKEN ERROR');
        }
        if (!$this->ctx->isLoggedIn()) {
            return Response::jsonError('请先登录');
        }
        $cardCode = $this->ctx->request->postString('card_code');
        if ($cardCode === '') {
            return Response::jsonError('请输入卡密代码');
        }
        $result = ($this->ctx->services()->billing()->cards())->redeemCardResult($cardCode, $this->ctx->uid());
        if (!$result->isSucceeded()) {
            return Response::jsonError($result->message, $result->code);
        }
        return Response::jsonSuccess([
            'storage_added' => $result->storageAdded,
            'traffic_added' => $result->trafficAdded,
            'resource_info' => ($this->ctx->services()->user()->quota())->resourceInfo($this->ctx->uid()),
        ], $result->message);
    }
}
