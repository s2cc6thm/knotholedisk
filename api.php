<?php

declare(strict_types=1);

use RainbowDrive\Api\ApiAuthService;
use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Api\CloudApiDrive;
use RainbowDrive\Api\CloudApiException;
use RainbowDrive\Api\CloudApiMessages;
use RainbowDrive\Api\CloudApiQuota;
use RainbowDrive\Api\CloudApiShop;
use RainbowDrive\Api\CloudApiUpload;
use RainbowDrive\Api\Manifest\ApiManifest;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Logger;
use RainbowDrive\Mail\EmailSender;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

$DB = App::db();
$conf = App::conf();
$clientip = App::clientIp();
$stor = App::stor();

$apiManifest = ApiManifest::all();
$apiAuth = new ApiAuthService($DB, $conf, $clientip);

try {
    ApiHelper::applyCors($conf);
    if (empty($conf['api_open']) || (string) $conf['api_open'] !== '1') {
        ApiHelper::error(ApiCode::DISABLED->value, '系统 API 未开启');
    }

    $params = ApiHelper::readParams();
    $action = trim((string) ($params['action'] ?? ''));
    if ($action === '') {
        ApiHelper::error(ApiCode::INVALID_PARAM->value, '缺少 action 参数');
    }
    $definition = $apiManifest['actions'][$action] ?? null;
    if (!is_array($definition)) {
        ApiHelper::error(ApiCode::INVALID_PARAM->value, '未知的 action');
    }
    $module = (string) $definition['module'];
    if (!ApiHelper::isModuleEnabled($conf, $module)) {
        ApiHelper::error(ApiCode::DISABLED->value, '该模块接口未开放：' . $module);
    }

    $isPublic = !empty($definition['public']);
    $authUser = $isPublic ? null : $apiAuth->authenticate();
    $authUid = is_array($authUser) ? intval($authUser['uid']) : 0;

    $makeDrive = static fn (): CloudApiDrive => new CloudApiDrive($DB, $authUid, $conf, $authUser);
    $makeShop = static fn (): CloudApiShop => new CloudApiShop($DB, $authUid, $conf, $makeDrive(), $authUser);
    $makeUpload = static fn (): CloudApiUpload => new CloudApiUpload($DB, $authUid, $conf, $stor, $makeDrive(), $authUser);
    $makeQuota = static fn (): CloudApiQuota => new CloudApiQuota($DB, $authUid, $conf);
    $makeMessages = static fn (): CloudApiMessages => new CloudApiMessages($DB, $authUid, $conf);

    switch ($action) {
        case 'system_info': {
            $modules = [];
            foreach ($apiManifest['modules'] as $code => $meta) {
                $modules[$code] = ApiHelper::isModuleEnabled($conf, $code);
            }
            $emailSender = EmailSender::fromDatabase($DB);
            ApiHelper::success([
                'api_version' => $apiManifest['version'],
                'modules' => $modules,
                'registration_open' => !empty($conf['userlogin']) && (string) $conf['userlogin'] === '1',
                'email_verification_required' => $emailSender->isReady(),
                'upload' => ['limit_mb' => intval($conf['upload_size'] ?? 0), 'chunk_size' => 8 * 1024 * 1024],
                'payment_methods' => $makeShop()->paymentMethods(),
            ]);
        }
        case 'register_send_code':
            ApiHelper::requireUserSystemEnabled($conf);
            $apiAuth->sendRegisterCode(trim((string) ($params['email'] ?? '')));
            ApiHelper::success(['sent' => true, 'expires_in' => 600]);
        case 'register':
            ApiHelper::success($apiAuth->registerUser($params));
        case 'login':
            ApiHelper::success($apiAuth->loginUser($params));
        case 'account_profile':
            ApiHelper::success([
                'uid' => $authUid,
                'username' => (string) ($authUser['username'] ?? ''),
                'nickname' => (string) ($authUser['nickname'] ?? ''),
                'email' => (string) ($authUser['email'] ?? ''),
                'level' => intval($authUser['level'] ?? 0),
                'enable' => intval($authUser['enable'] ?? 0),
                'addtime' => $authUser['addtime'] ?? null,
                'lasttime' => $authUser['lasttime'] ?? null,
                'loginip' => (string) ($authUser['loginip'] ?? ''),
            ]);
        case 'account_update':
            ApiHelper::success($apiAuth->updateAccount($authUid, $params));
        case 'account_change_password':
            ApiHelper::success($apiAuth->changePassword($authUid, $params));
        case 'file_list':
            ApiHelper::success($makeDrive()->fileList($params));
        case 'file_info':
            ApiHelper::success(['file' => $makeDrive()->fileInfo($params)]);
        case 'file_rename':
            ApiHelper::success(['file' => $makeDrive()->fileRename($params)]);
        case 'file_delete':
            ApiHelper::success($makeDrive()->fileDelete($params));
        case 'file_batch_delete':
            ApiHelper::success($makeDrive()->fileBatchDelete($params));
        case 'file_toggle_hide':
            ApiHelper::success($makeDrive()->fileToggleHide($params));
        case 'file_set_password':
            ApiHelper::success($makeDrive()->fileSetPassword($params));
        case 'file_get_password':
            ApiHelper::success($makeDrive()->fileGetPassword($params));
        case 'file_set_description':
            ApiHelper::success($makeDrive()->fileSetDescription($params));
        case 'file_get_description':
            ApiHelper::success($makeDrive()->fileGetDescription($params));
        case 'file_set_price':
            ApiHelper::success($makeDrive()->fileSetPrice($params));
        case 'file_batch_rename':
            ApiHelper::success($makeDrive()->fileBatchRename($params));
        case 'file_batch_set_password':
            ApiHelper::success($makeDrive()->fileBatchSetPassword($params));
        case 'file_copy':
            ApiHelper::success($makeDrive()->fileCopy($params));
        case 'file_batch_copy':
            ApiHelper::success($makeDrive()->fileBatchCopy($params));
        case 'file_move':
            ApiHelper::success($makeDrive()->fileMove($params));
        case 'upload_prepare':
            ApiHelper::success($makeUpload()->prepare($params));
        case 'upload_part':
            ApiHelper::success($makeUpload()->part($params, $_FILES));
        case 'upload_complete':
            ApiHelper::success($makeUpload()->complete($params));
        case 'recycle_list':
            ApiHelper::success($makeDrive()->recycleList($params));
        case 'recycle_restore':
            ApiHelper::success($makeDrive()->recycleRestore($params));
        case 'recycle_purge':
            ApiHelper::success($makeDrive()->recyclePurge($params));
        case 'folder_list':
            ApiHelper::success($makeDrive()->folderList($params));
        case 'folder_create':
            ApiHelper::success(['folder' => $makeDrive()->folderCreate($params)]);
        case 'folder_rename':
            ApiHelper::success(['folder' => $makeDrive()->folderRename($params)]);
        case 'folder_delete':
            ApiHelper::success($makeDrive()->folderDelete($params));
        case 'folder_sort':
            ApiHelper::success($makeDrive()->folderSort($params));
        case 'folder_move':
            ApiHelper::success($makeDrive()->folderMove($params));
        case 'folder_share_get':
            ApiHelper::success(['folder' => $makeDrive()->folderShareGet($params)]);
        case 'folder_share_set':
            ApiHelper::success(['folder' => $makeDrive()->folderShareSet($params)]);
        case 'file_share_get':
            ApiHelper::success(['file' => $makeDrive()->fileShareGet($params)]);
        case 'file_share_set':
            ApiHelper::success(['file' => $makeDrive()->fileShareSet($params)]);
        case 'file_share_revoke':
            ApiHelper::success($makeDrive()->fileShareRevoke($params));
        case 'share_list':
            ApiHelper::success($makeDrive()->shareList($params));
        case 'transfer_preview':
            ApiHelper::success($makeDrive()->transferPreview($params));
        case 'transfer':
            ApiHelper::success($makeDrive()->transfer($params));
        case 'quota_info':
            ApiHelper::success($makeQuota()->info());
        case 'stats_summary':
            ApiHelper::success($makeQuota()->statsSummary());
        case 'disk_usage':
            ApiHelper::success($makeQuota()->diskUsage());
        case 'traffic_logs':
            ApiHelper::success($makeQuota()->trafficLogs($params));
        case 'redeem':
            ApiHelper::success($makeQuota()->redeem($params));
        case 'redeem_history':
            ApiHelper::success($makeQuota()->redeemHistory($params));
        case 'shop_products':
            ApiHelper::success($makeShop()->products());
        case 'shop_order_create': {
            $res = $makeShop()->orderCreate($params);
            $paid = !empty($res['paid']);
            unset($res['paid']);
            ApiHelper::success(['order' => $res, 'paid' => $paid]);
        }
        case 'shop_order_list':
            ApiHelper::success($makeShop()->orderList($params));
        case 'shop_order_detail':
            ApiHelper::success(['order' => $makeShop()->orderDetail($params)]);
        case 'shop_order_submit_paid':
            ApiHelper::success(['order' => $makeShop()->orderSubmitPaid($params)]);
        case 'shop_order_cancel':
            ApiHelper::success(['order' => $makeShop()->orderCancel($params)]);
        case 'file_order_create': {
            $res = $makeShop()->fileOrderCreate($params);
            $already = !empty($res['already_entitled']);
            $paid = !empty($res['paid']);
            unset($res['already_entitled'], $res['paid']);
            ApiHelper::success(['order' => $res, 'already_entitled' => $already, 'paid' => $paid]);
        }
        case 'file_order_detail':
            ApiHelper::success(['order' => $makeShop()->fileOrderDetail($params)]);
        case 'file_order_list':
            ApiHelper::success($makeShop()->fileOrderList($params));
        case 'file_order_submit_paid':
            ApiHelper::success(['order' => $makeShop()->fileOrderSubmitPaid($params)]);
        case 'wallet_info':
            ApiHelper::success($makeShop()->walletInfo());
        case 'wallet_ledger':
            ApiHelper::success($makeShop()->walletLedger($params));
        case 'wallet_withdraw':
            ApiHelper::success(['withdrawal' => $makeShop()->walletWithdraw($params, $_FILES)]);
        case 'wallet_withdrawals':
            ApiHelper::success($makeShop()->walletWithdrawals($params));
        case 'message_list':
            ApiHelper::success($makeMessages()->conversations());
        case 'message_thread':
            ApiHelper::success($makeMessages()->thread($params));
        case 'message_mark_read':
            ApiHelper::success($makeMessages()->markRead($params));
        case 'message_send':
            ApiHelper::success($makeMessages()->send($params));
        case 'message_reply':
            ApiHelper::success($makeMessages()->reply($params));
        case 'message_delete':
            ApiHelper::success($makeMessages()->delete($params));
        case 'message_unread':
            ApiHelper::success($makeMessages()->unread());
        case 'announcement_list':
            ApiHelper::success($makeMessages()->announcements($params));
        default:
            ApiHelper::error(ApiCode::INVALID_PARAM->value, '未知的 action');
    }
} catch (CloudApiException $e) {
    ApiHelper::error(intval($e->getCode()) ?: ApiCode::ERROR->value, $e->getMessage());
} catch (Throwable $e) {
    Logger::error('API error: ' . $e->getMessage());
    ApiHelper::error(ApiCode::INTERNAL_ERROR->value, '服务器内部错误，请稍后重试');
}
