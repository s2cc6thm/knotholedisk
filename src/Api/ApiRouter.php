<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Api\Manifest\ApiManifest;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;

final class ApiRouter
{
    /**
     * @var array<string, array{service: string, method: string, args?: 'none'|'files', wrap?: string}>
     */
    private const ROUTES = [
        'system_info' => ['service' => 'system', 'method' => 'systemInfo', 'args' => 'none'],
        'register_send_code' => ['service' => 'auth', 'method' => 'registerSendCode'],
        'register' => ['service' => 'auth', 'method' => 'registerUser'],
        'login' => ['service' => 'auth', 'method' => 'loginUser'],
        'account_profile' => ['service' => 'account', 'method' => 'profile', 'args' => 'none'],
        'account_update' => ['service' => 'account', 'method' => 'accountUpdate'],
        'account_change_password' => ['service' => 'account', 'method' => 'accountChangePassword'],

        'file_list' => ['service' => 'files', 'method' => 'fileList'],
        'file_info' => ['service' => 'files', 'method' => 'fileInfo', 'wrap' => 'file'],
        'file_rename' => ['service' => 'files', 'method' => 'fileRename', 'wrap' => 'file'],
        'file_delete' => ['service' => 'files', 'method' => 'fileDelete'],
        'file_batch_delete' => ['service' => 'files', 'method' => 'fileBatchDelete'],
        'file_toggle_hide' => ['service' => 'files', 'method' => 'fileToggleHide'],
        'file_set_password' => ['service' => 'files', 'method' => 'fileSetPassword'],
        'file_get_password' => ['service' => 'files', 'method' => 'fileGetPassword'],
        'file_set_description' => ['service' => 'files', 'method' => 'fileSetDescription'],
        'file_get_description' => ['service' => 'files', 'method' => 'fileGetDescription'],
        'file_set_price' => ['service' => 'files', 'method' => 'fileSetPrice'],
        'file_batch_rename' => ['service' => 'files', 'method' => 'fileBatchRename'],
        'file_batch_set_password' => ['service' => 'files', 'method' => 'fileBatchSetPassword'],
        'file_copy' => ['service' => 'files', 'method' => 'fileCopy'],
        'file_batch_copy' => ['service' => 'files', 'method' => 'fileBatchCopy'],
        'file_move' => ['service' => 'files', 'method' => 'fileMove'],

        'upload_prepare' => ['service' => 'upload', 'method' => 'prepare'],
        'upload_part' => ['service' => 'upload', 'method' => 'part', 'args' => 'files'],
        'upload_complete' => ['service' => 'upload', 'method' => 'complete'],

        'recycle_list' => ['service' => 'recycle', 'method' => 'recycleList'],
        'recycle_restore' => ['service' => 'recycle', 'method' => 'recycleRestore'],
        'recycle_purge' => ['service' => 'recycle', 'method' => 'recyclePurge'],

        'folder_list' => ['service' => 'folders', 'method' => 'folderList'],
        'folder_create' => ['service' => 'folders', 'method' => 'folderCreate', 'wrap' => 'folder'],
        'folder_rename' => ['service' => 'folders', 'method' => 'folderRename', 'wrap' => 'folder'],
        'folder_delete' => ['service' => 'folders', 'method' => 'folderDelete'],
        'folder_sort' => ['service' => 'folders', 'method' => 'folderSort'],
        'folder_move' => ['service' => 'folders', 'method' => 'folderMove'],
        'folder_share_get' => ['service' => 'folders', 'method' => 'folderShareGet', 'wrap' => 'folder'],
        'folder_share_set' => ['service' => 'folders', 'method' => 'folderShareSet', 'wrap' => 'folder'],

        'file_share_get' => ['service' => 'files', 'method' => 'fileShareGet', 'wrap' => 'file'],
        'file_share_set' => ['service' => 'files', 'method' => 'fileShareSet', 'wrap' => 'file'],
        'file_share_revoke' => ['service' => 'files', 'method' => 'fileShareRevoke'],
        'share_list' => ['service' => 'folders', 'method' => 'shareList'],
        'transfer_preview' => ['service' => 'transfer', 'method' => 'transferPreview'],
        'transfer' => ['service' => 'transfer', 'method' => 'transfer'],

        'quota_info' => ['service' => 'quota', 'method' => 'info', 'args' => 'none'],
        'stats_summary' => ['service' => 'quota', 'method' => 'statsSummary', 'args' => 'none'],
        'disk_usage' => ['service' => 'quota', 'method' => 'diskUsage', 'args' => 'none'],
        'traffic_logs' => ['service' => 'quota', 'method' => 'trafficLogs'],
        'redeem' => ['service' => 'quota', 'method' => 'redeem'],
        'redeem_history' => ['service' => 'quota', 'method' => 'redeemHistory'],

        'shop_products' => ['service' => 'shop', 'method' => 'products', 'args' => 'none'],
        'shop_order_create' => ['service' => 'shop', 'method' => 'orderCreate'],
        'shop_order_list' => ['service' => 'shop', 'method' => 'orderList'],
        'shop_order_detail' => ['service' => 'shop', 'method' => 'orderDetail', 'wrap' => 'order'],
        'shop_order_submit_paid' => ['service' => 'shop', 'method' => 'orderSubmitPaid', 'wrap' => 'order'],
        'shop_order_cancel' => ['service' => 'shop', 'method' => 'orderCancel', 'wrap' => 'order'],
        'file_order_create' => ['service' => 'fileOrder', 'method' => 'fileOrderCreate'],
        'file_order_detail' => ['service' => 'fileOrder', 'method' => 'fileOrderDetail', 'wrap' => 'order'],
        'file_order_list' => ['service' => 'fileOrder', 'method' => 'fileOrderList'],
        'file_order_submit_paid' => ['service' => 'fileOrder', 'method' => 'fileOrderSubmitPaid', 'wrap' => 'order'],
        'wallet_info' => ['service' => 'wallet', 'method' => 'walletInfo', 'args' => 'none'],
        'wallet_ledger' => ['service' => 'wallet', 'method' => 'walletLedger'],
        'wallet_withdraw' => ['service' => 'wallet', 'method' => 'walletWithdraw', 'args' => 'files'],
        'wallet_withdrawals' => ['service' => 'wallet', 'method' => 'walletWithdrawals'],

        'message_list' => ['service' => 'messages', 'method' => 'conversations', 'args' => 'none'],
        'message_thread' => ['service' => 'messages', 'method' => 'thread'],
        'message_mark_read' => ['service' => 'messages', 'method' => 'markRead'],
        'message_send' => ['service' => 'messages', 'method' => 'send'],
        'message_reply' => ['service' => 'messages', 'method' => 'reply'],
        'message_delete' => ['service' => 'messages', 'method' => 'delete'],
        'message_unread' => ['service' => 'messages', 'method' => 'unread', 'args' => 'none'],
        'announcement_list' => ['service' => 'messages', 'method' => 'announcements'],
    ];

    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private ConnectionInterface $db,
        private array $conf,
        private string $clientIp,
        private StorageInterface $stor
    ) {
    }

    /**
     * @return list<string>
     */
    public static function registeredActions(): array
    {
        return array_keys(self::ROUTES);
    }

    /**
     * @param array<string, mixed> $rawInput
     * @param array<string, mixed> $files
     */
    public function dispatch(string $action, array $rawInput, array $files = [], string $authorizationHeader = ''): mixed
    {
        if (empty($this->conf['api_open']) || (string) $this->conf['api_open'] !== '1') {
            ApiHelper::fail('系统 API 未开启', ApiCode::DISABLED->value);
        }
        if ($action === '') {
            ApiHelper::fail('缺少 action 参数', ApiCode::INVALID_PARAM->value);
        }

        $manifest = ApiManifest::all();
        $definition = $manifest['actions'][$action] ?? null;
        $route = self::ROUTES[$action] ?? null;
        if (!is_array($definition) || $route === null) {
            ApiHelper::fail('未知的 action', ApiCode::INVALID_PARAM->value);
        }

        $module = (string) $definition['module'];
        if (!ApiHelper::isModuleEnabled($this->conf, $module)) {
            ApiHelper::fail('该模块接口未开放：' . $module, ApiCode::DISABLED->value);
        }

        $apiAuth = new ApiAuthService($this->db, $this->conf, $this->clientIp);
        $isPublic = !empty($definition['public']);
        $authUser = $isPublic ? null : $apiAuth->authenticate($authorizationHeader);
        $authUid = is_array($authUser) ? intval($authUser['uid']) : 0;

        $factory = new ApiServiceFactory($this->db, $this->stor, $this->conf, $this->clientIp, $authUid, $authUser, $manifest, $apiAuth);
        $service = $factory->resolve($route['service']);
        $method = $route['method'];
        $input = ApiInput::fromArray($rawInput);
        $args = $route['args'] ?? 'input';
        $result = match ($args) {
            'none' => $service->{$method}(),
            'files' => $service->{$method}($input, UploadedFiles::fromArray($files)),
            default => $service->{$method}($input),
        };

        return isset($route['wrap']) ? [$route['wrap'] => $result] : $result;
    }
}
