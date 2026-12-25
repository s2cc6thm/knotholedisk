<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class MessagesController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $isAjaxRequest = $request->queryString('ajax') !== '' || $request->postString('ajax') === '1';
        if (!$this->ctx->isAdmin()) {
            if ($isAjaxRequest) {
                return Response::json(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], 401);
            }
            $this->ctx->auth->requireAdmin('login.php');
        }
        $service = $this->ctx->services()->admin()->messageAdmin();
        $csrf = Security::csrfToken();
        $flash = '';
        if ($request->isPost()) {
            $isAjax = $request->postString('ajax') === '1';
            if (!Http::checkRefererHost()) {
                $flash = '请求来源无效，请刷新页面后重试。';
                if ($isAjax) {
                    return Response::json(['ok' => false, 'msg' => $flash], 403);
                }
            } elseif (!Security::csrfVerify()) {
                $flash = '请求已失效，请刷新页面后重试。';
                if ($isAjax) {
                    return Response::json(['ok' => false, 'msg' => $flash], 403);
                }
            } else {
                $action = $request->postString('action');
                if ($action === 'reply' || $action === 'delete') {
                    $result = $action === 'reply'
                        ? $service->reply($request->postInt('id'), $request->postString('content'))
                        : $service->delete($request->postInt('id'));
                    if ($isAjax) {
                        return Response::json($result['json'], intval($result['status'] ?? 200));
                    }
                    if (isset($result['redirect'])) {
                        return Response::redirect((string) $result['redirect']);
                    }
                    $flash = (string) ($result['flash'] ?? '');
                } else {
                    $flash = '无效操作。';
                    if ($isAjax) {
                        return Response::json(['ok' => false, 'msg' => $flash], 400);
                    }
                }
            }
        }
        if ($request->queryString('ajax') === 'thread') {
            $payload = $service->threadPayload($request->queryInt('id'));
            return Response::json($payload['json'], intval($payload['status']));
        }
        if ($request->queryString('ajax') === 'list') {
            $payload = $service->listPayloadResponse();
            return Response::json($payload['json'], intval($payload['status']));
        }
        if ($request->hasQuery('sent')) {
            $flash = '回复已发送。';
        } elseif ($request->hasQuery('deleted')) {
            $flash = '会话已删除。';
        }
        $conversations = $service->conversations();
        return Response::html(View::htmlAdmin('admin/pages/messages', [
            'title' => '用户消息',
            'pageCss' => ['admin-messages.css'],
            'pageJs' => ['messages/utils.js', 'messages/api.js', 'messages/render.js', 'messages/app.js', 'admin-messages/core.js', 'admin-messages/list.js', 'admin-messages/thread.js', 'admin-messages/compose.js'],
            'csrf' => $csrf,
            'flash' => $flash,
            'listItems' => $service->listPayload($conversations),
            'totalCount' => count($conversations),
            'unreadCount' => $service->unreadCount($conversations),
            'initialOpenId' => $service->resolveInitialOpenId($conversations, $request->queryInt('id')),
        ]));
    }
}
