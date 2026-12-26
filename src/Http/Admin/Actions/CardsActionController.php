<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use KnotholeDisk\Admin\Input\AdminCardCustomInput;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;

final class CardsActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch('');
    }

    public function dispatch(string $action): Response
    {
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->cardAdmin();
        $cards = $this->ctx->services()->billing()->cards();
        switch ($action) {
            case 'create_card':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                $result = $service->createCustom(AdminCardCustomInput::fromRequest($request, $this->ctx->uid()));
                if (empty($result['ok'])) {
                    return Response::jsonError((string) ($result['msg'] ?? '生成失败'));
                }
                return Response::jsonSuccess([], '成功生成' . intval($result['count'] ?? 0) . '张卡密');
            case 'disable_card':
            case 'enable_card':
            case 'delete_card':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                $cardId = $request->postInt('id');
                if ($cardId <= 0) {
                    return Response::jsonError('卡密ID错误');
                }
                $ok = $action === 'disable_card' ? $cards->disableCard($cardId) : ($action === 'enable_card' ? $cards->enableCard($cardId) : $cards->deleteCard($cardId));
                if (!$ok) {
                    return Response::jsonError($action === 'disable_card' ? '禁用失败' : ($action === 'enable_card' ? '启用失败' : '删除失败'));
                }
                return Response::jsonSuccess([], $action === 'disable_card' ? '禁用成功' : ($action === 'enable_card' ? '启用成功' : '删除成功'));
            case 'delete_used_cards':
                if (!$this->ctx->csrf()->verifyRequest()) {
                    return Response::jsonError('CSRF TOKEN ERROR');
                }
                if (!$this->ctx->isAdmin()) {
                    return Response::jsonError('请先登录');
                }
                if ($service->deleteUsed()) {
                    return Response::jsonSuccess([], '已删除已使用卡密');
                }
                return Response::jsonError('删除失败');
            case 'export_unused_cards':
            case 'export_unused_cards_txt':
                if (!$this->ctx->isAdmin()) {
                    return Response::text('', 403);
                }
                $cardType = $request->queryString('card_type');
                $safeType = preg_replace('/[^a-zA-Z0-9_-]/', '', $cardType) ?? '';
                $filename = 'unused_cards' . ($safeType !== '' ? '_' . $safeType : '') . '.txt';
                $body = '';
                foreach ($service->unusedCodes($cardType) as $code) {
                    $body .= $code . "\n";
                }
                return Response::text($body)->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
            case 'card_statistics':
                return Response::json(array_merge(['code' => 0], $cards->statistics()));
            default:
                return Response::jsonError('No Act', -4);
        }
    }
}
