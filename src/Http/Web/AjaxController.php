<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Http\Actions\CardsActionController;
use RainbowDrive\Http\Actions\DriveActionController;
use RainbowDrive\Http\Actions\FilesActionController;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

final class AjaxController extends Controller
{
    private const READ_ONLY_ACTIONS = [
        'list',
        'get_share_info',
        'get_password',
        'get_description',
        'get_file_share_info',
        'transfer_preview',
        'card_statistics',
    ];

    private const DRIVE_ACTIONS = [
        'create', 'rename', 'delete', 'batch_delete', 'sort', 'move',
        'get_share_info', 'set_share', 'rename_file', 'get_password',
        'set_password', 'get_description', 'set_description', 'batch_rename',
        'batch_set_password', 'batch_copy', 'get_file_share_info',
        'set_file_share', 'transfer_preview', 'transfer', 'list',
    ];

    private const FILE_ACTIONS = ['toggle_hide', 'sync_guest_ids', 'setFilePrice', 'deleteFile', 'sort_items'];

    private const CARD_ACTIONS = [
        'create_card',
        'disable_card',
        'enable_card',
        'delete_card',
        'card_statistics',
        'redeem_card',
    ];

    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        if (intval($conf['forcelogin'] ?? 0) === 1 && !$this->ctx->isLoggedIn()) {
            return Response::jsonError('请先登录后上传');
        }
        $request = $this->ctx->request;
        $act = $request->queryString('act');
        if (!Http::checkRefererHost()) {
            return Response::json(['code' => 403], 403);
        }
        $isKnown = in_array($act, self::DRIVE_ACTIONS, true)
            || in_array($act, self::FILE_ACTIONS, true)
            || in_array($act, self::CARD_ACTIONS, true);
        if (!$isKnown) {
            return Response::jsonError('No Act', ApiCode::NO_ACTION->value);
        }
        if (!in_array($act, self::READ_ONLY_ACTIONS, true)) {
            if (!$request->isPost()) {
                return Response::jsonError('仅支持 POST 请求');
            }
            if (!Security::csrfVerify()) {
                return Response::jsonError('CSRF TOKEN ERROR');
            }
        }
        if (in_array($act, self::DRIVE_ACTIONS, true)) {
            return (new DriveActionController($this->ctx))->dispatch($act);
        }
        if (in_array($act, self::FILE_ACTIONS, true)) {
            return (new FilesActionController($this->ctx))->dispatch($act);
        }
        return (new CardsActionController($this->ctx))->dispatch($act);
    }
}
