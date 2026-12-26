<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Http\Admin\Actions\CardsActionController;
use KnotholeDisk\Http\Admin\Actions\OverviewActionController;
use KnotholeDisk\Http\Admin\Actions\SettingsActionController;
use KnotholeDisk\Http\Admin\Actions\TrafficActionController;
use KnotholeDisk\Http\Admin\Actions\UsersActionController;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;

final class AjaxController extends Controller
{
    private const ACTION_GROUPS = [
        'getcount' => 'overview',
        'get_popup_notice' => 'overview',
        'get_update_notice' => 'overview',
        'iptype' => 'overview',
        'set' => 'settings',
        'userList' => 'users',
        'setUserEnable' => 'users',
        'saveUserInfo' => 'users',
        'saveUserQuota' => 'users',
        'delUser' => 'users',
        'create_card' => 'cards',
        'disable_card' => 'cards',
        'enable_card' => 'cards',
        'delete_card' => 'cards',
        'delete_used_cards' => 'cards',
        'export_unused_cards' => 'cards',
        'export_unused_cards_txt' => 'cards',
        'card_statistics' => 'cards',
        'test_traffic_log' => 'traffic',
        'check_traffic_reset_status' => 'traffic',
        'fix_traffic_reset' => 'traffic',
    ];

    private const READ_ONLY_ACTIONS = [
        'getcount',
        'get_popup_notice',
        'get_update_notice',
        'iptype',
        'userList',
        'card_statistics',
        'export_unused_cards',
        'export_unused_cards_txt',
        'check_traffic_reset_status',
    ];

    public function handle(): Response
    {
        if (!$this->ctx->isAdmin()) {
            return Response::jsonError('请先登录', -1, 401);
        }
        $request = $this->ctx->request;
        $act = $request->queryString('act');
        if (!Http::checkRefererHost()) {
            return Response::json(['code' => 403], 403);
        }
        $group = self::ACTION_GROUPS[$act] ?? null;
        if ($group === null) {
            return Response::jsonError('No Act', -4);
        }
        if (!in_array($act, self::READ_ONLY_ACTIONS, true)) {
            if (!$request->isPost()) {
                return Response::jsonError('仅支持 POST 请求');
            }
            if (!$this->ctx->csrf()->verifyRequest()) {
                return Response::jsonError('CSRF TOKEN ERROR');
            }
        }
        $controller = match ($group) {
            'overview' => new OverviewActionController($this->ctx),
            'settings' => new SettingsActionController($this->ctx),
            'users' => new UsersActionController($this->ctx),
            'cards' => new CardsActionController($this->ctx),
            default => new TrafficActionController($this->ctx),
        };
        return $controller->dispatch($act);
    }
}
