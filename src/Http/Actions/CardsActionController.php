<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Actions;

use RainbowDrive\Billing\CardType;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;

final class CardsActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch($this->ctx->request->queryString('act'));
    }

    public function dispatch(string $action): Response
    {
        return match ($action) {
            'create_card' => $this->createCard(),
            'disable_card' => $this->toggleCard('disable'),
            'enable_card' => $this->toggleCard('enable'),
            'delete_card' => $this->toggleCard('delete'),
            'card_statistics' => $this->statistics(),
            'redeem_card' => $this->redeemCard(),
            default => Response::jsonError('未知操作', ApiCode::NO_ACTION->value),
        };
    }

    private function createCard(): Response
    {
        if (!Security::csrfVerify()) {
            return Response::jsonError('CSRF TOKEN ERROR');
        }
        if (!$this->ctx->isAdmin()) {
            return Response::jsonError('请先登录');
        }
        $request = $this->ctx->request;
        $cardType = $request->postString('card_type', CardType::STORAGE);
        $storageQuota = $request->postInt('storage_quota');
        $trafficQuota = $request->postInt('traffic_quota');
        $expireDays = $request->postInt('expire_days');
        $remarkRaw = $request->postString('remark');
        $remark = $remarkRaw !== '' ? htmlspecialchars($remarkRaw, ENT_QUOTES, 'UTF-8') : null;
        $count = $request->postInt('count', 1);
        if ($count < 1 || $count > 100) {
            return Response::jsonError('生成数量必须在1-100之间');
        }
        if ($cardType === CardType::STORAGE && $storageQuota <= 0) {
            return Response::jsonError('存储空间卡密必须设置存储配额');
        }
        if ($cardType === CardType::TRAFFIC && $trafficQuota <= 0) {
            return Response::jsonError('流量配额卡密必须设置流量配额');
        }
        if ($cardType === CardType::BOTH && ($storageQuota <= 0 || $trafficQuota <= 0)) {
            return Response::jsonError('存储+流量卡密必须同时设置存储和流量配额');
        }
        $cards = $this->ctx->services()->billing()->cards();
        $successCount = 0;
        for ($i = 0; $i < $count; $i++) {
            if ($cards->createCard($cardType, $storageQuota, $trafficQuota, $expireDays, $remark, $this->ctx->uid()) !== false) {
                $successCount++;
            }
        }
        return Response::jsonSuccess([], '成功生成' . $successCount . '张卡密');
    }

    private function toggleCard(string $operation): Response
    {
        if (!Security::csrfVerify()) {
            return Response::jsonError('CSRF TOKEN ERROR');
        }
        if (!$this->ctx->isAdmin()) {
            return Response::jsonError('请先登录');
        }
        $cardId = $this->ctx->request->postInt('id');
        if ($cardId <= 0) {
            return Response::jsonError('卡密ID错误');
        }
        $cards = $this->ctx->services()->billing()->cards();
        $ok = match ($operation) {
            'disable' => $cards->disableCard($cardId),
            'enable' => $cards->enableCard($cardId),
            default => $cards->deleteCard($cardId),
        };
        if (!$ok) {
            return Response::jsonError($operation === 'disable' ? '禁用失败' : ($operation === 'enable' ? '启用失败' : '删除失败'));
        }
        return Response::jsonSuccess([], $operation === 'disable' ? '禁用成功' : ($operation === 'enable' ? '启用成功' : '删除成功'));
    }

    private function statistics(): Response
    {
        if (!$this->ctx->isAdmin()) {
            return Response::jsonError('请先登录');
        }
        return Response::json(['code' => ApiCode::OK->value] + ($this->ctx->services()->billing()->cards())->statistics());
    }

    private function redeemCard(): Response
    {
        if (!Security::csrfVerify()) {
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
