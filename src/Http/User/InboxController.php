<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Message\UserConversationRecord;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\Input\UserInboxPostInput;
use RainbowDrive\User\UserRecord;

final class InboxController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $isAjaxPost = $request->postString('ajax') === '1';
        $isAjaxRequest = $request->hasQuery('ajax') || ($request->isPost() && $isAjaxPost);
        if (!$this->ctx->isLoggedIn()) {
            if ($isAjaxRequest) {
                return Response::json(['ok' => false, 'msg' => '登录状态已失效，请重新登录后重试。'], 401);
            }
            return Response::redirect('login.php');
        }
        $uid = $this->ctx->uid();
        $user = UserRecord::fromRow($this->ctx->auth->userRow() ?? []);
        $service = $this->ctx->services()->user()->userInbox();
        $flash = '';
        if ($request->isPost()) {
            $outcome = $service->handlePost($uid, $user, UserInboxPostInput::fromRequest($request), $isAjaxPost);
            $type = (string) ($outcome['type'] ?? '');
            if ($type === 'json') {
                $payload = is_array($outcome['payload'] ?? null) ? $outcome['payload'] : [];
                return Response::json($payload, intval($outcome['status'] ?? 200));
            }
            if ($type === 'redirect') {
                return Response::redirect((string) ($outcome['location'] ?? 'inbox.php'));
            }
            $flash = (string) ($outcome['flash'] ?? '');
        }
        if ($request->queryString('ajax') === 'thread') {
            $result = $service->threadPayload($uid, $user, $request->queryInt('id'));
            $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];
            return Response::json($payload, intval($result['status'] ?? 200));
        }
        if ($request->queryString('ajax') === 'list') {
            return Response::json($service->listPayload($uid));
        }
        if ($request->hasQuery('deleted')) {
            $flash = '会话已删除。';
        }
        $conversationRecords = $service->conversations($uid);
        $conversations = array_map(static fn (UserConversationRecord $record): array => $record->toArray(), $conversationRecords);
        $conversationCount = count($conversationRecords);
        return Response::html(View::htmlPage('user/inbox', [
            'title' => '消息 - ' . (string) ($conf['title'] ?? ''),
            'csrf' => Security::csrfToken(),
            'flash' => $flash,
            'conversations' => $conversations,
            'conversationCount' => $conversationCount,
            'unreadCount' => $service->unreadCount($uid),
            'initialOpenId' => $service->initialOpenId($conversationRecords, $request->queryInt('id')),
            'defaultAvatar' => '../assets/img/avatar.png',
            'composeOpen' => $conversationCount === 0 || $flash !== '',
            'verifyConfig' => Security::humanVerifyClientConfig(),
            'pageCss' => ['inbox.css'],
            'pageJs' => [
                'user/page-data.js',
                'verify/providers.js',
                'verify/widget.js',
                'messages/utils.js',
                'messages/api.js',
                'messages/render.js',
                'messages/compose.js',
                'messages/app.js',
                'inbox/core.js',
                'inbox/list.js',
                'inbox/thread.js',
                'inbox/compose.js',
            ],
        ]));
    }
}
