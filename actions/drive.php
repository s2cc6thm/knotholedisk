<?php

declare(strict_types=1);

use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Api\CloudApiDrive;
use RainbowDrive\Api\CloudApiException;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\File\GuestDriveService;

if (!defined('APP_BOOTED') || !defined('AJAX_ACTION')) {
    http_response_code(404);
    exit;
}

$in = array_merge($_GET, $_POST);
$driveAct = (string) ($in['act'] ?? '');
$db = App::db();
$conf = App::conf();

try {
    if (!Auth::isUser()) {
        $guestDrive = new GuestDriveService($db, App::stor(), $conf, App::clientIp());
        switch ($driveAct) {
            case 'list':
                $files = $guestDrive->listFiles((int) ($in['parent_id'] ?? 0), trim((string) ($in['kw'] ?? '')));
                JsonResponse::send(['code' => ApiCode::OK->value, 'folders' => [], 'files' => $files, 'path' => [], 'quota' => ['code' => ApiCode::OK->value]]);
            case 'rename_file':
                $guestDrive->renameFile((int) ($in['file_id'] ?? 0), (string) ($in['new_name'] ?? ''));
                JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '重命名成功']);
            case 'get_password':
                JsonResponse::send(['code' => ApiCode::OK->value, 'password' => $guestDrive->getPassword((int) ($in['file_id'] ?? 0))]);
            case 'set_password':
                $guestDrive->setPassword((int) ($in['file_id'] ?? 0), (string) ($in['password'] ?? ''), (string) ($in['old_password'] ?? ''));
                JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '密码设置成功']);
            case 'get_description':
                JsonResponse::send(['code' => ApiCode::OK->value, 'description' => $guestDrive->getDescription((int) ($in['file_id'] ?? 0))]);
            case 'set_description':
                $guestDrive->setDescription((int) ($in['file_id'] ?? 0), (string) ($in['description'] ?? ''));
                JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '保存成功']);
            case 'get_file_share_info':
                JsonResponse::send(['code' => ApiCode::OK->value, 'data' => $guestDrive->getShareInfo((int) ($in['file_id'] ?? 0))]);
            case 'set_file_share':
                $data = $guestDrive->setShareInfo((int) ($in['file_id'] ?? 0), $in);
                JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '保存成功', 'data' => $data]);
            case 'batch_delete':
                $fileIds = isset($in['file_ids']) && is_array($in['file_ids']) ? $in['file_ids'] : [];
                $res = $guestDrive->batchDelete($fileIds);
                JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '成功删除 ' . $res['success'] . ' 项，失败 ' . $res['fail'] . ' 项']);
            default:
                ApiHelper::fail('请先登录', ApiCode::UNAUTHORIZED->value);
        }
    }

    $drive = new CloudApiDrive($db, Auth::id(), $conf, Auth::user(), App::stor(), App::clientIp());
    switch ($driveAct) {
        case 'create': {
            $res = $drive->folderCreate(['name' => $in['name'] ?? '', 'parent_id' => (int) ($in['parent_id'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '创建成功', 'folder_id' => (int) $res['folder_id']]);
        }
        case 'rename':
            $drive->folderRename(['folder_id' => (int) ($in['folder_id'] ?? 0), 'new_name' => $in['new_name'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '重命名成功']);
        case 'delete': {
            $res = $drive->folderDelete(['folder_id' => (int) ($in['folder_id'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '删除成功', 'deleted_files' => $res['deleted_files'], 'deleted_folders' => $res['deleted_folders']]);
        }
        case 'batch_delete': {
            $res = $drive->fileBatchDelete(['file_ids' => $in['file_ids'] ?? [], 'folder_ids' => $in['folder_ids'] ?? []]);
            $success = (int) $res['deleted_files'] + (int) $res['deleted_folders'];
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '成功删除 ' . $success . ' 项，失败 ' . (int) $res['failed'] . ' 项']);
        }
        case 'sort':
            $drive->folderSort(['folder_id' => (int) ($in['folder_id'] ?? 0), 'sort' => (int) ($in['sort'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '排序设置成功']);
        case 'move': {
            $res = $drive->folderMove(['target_folder_id' => (int) ($in['target_id'] ?? 0), 'folder_ids' => $in['folder_ids'] ?? [], 'file_ids' => $in['file_ids'] ?? []]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '成功移动 ' . ((int) $res['moved_folders'] + (int) $res['moved_files']) . ' 项']);
        }
        case 'get_share_info':
            JsonResponse::send(['code' => ApiCode::OK->value, 'data' => $drive->folderShareGet(['folder_id' => (int) ($in['folder_id'] ?? 0)])]);
        case 'set_share': {
            $res = $drive->folderShareSet([
                'folder_id' => (int) ($in['folder_id'] ?? 0),
                'share_need_pwd' => (int) ($in['share_need_pwd'] ?? 0),
                'share_pwd' => $in['share_pwd'] ?? '',
                'share_notice' => $in['share_notice'] ?? '',
            ]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '保存成功', 'share_key' => $res['share_key']]);
        }
        case 'rename_file':
            $drive->fileRename(['file_id' => (int) ($in['file_id'] ?? 0), 'new_name' => $in['new_name'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '重命名成功']);
        case 'get_password': {
            $res = $drive->fileGetPassword(['file_id' => (int) ($in['file_id'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'password' => $res['password']]);
        }
        case 'set_password':
            $drive->fileSetPassword(['file_id' => (int) ($in['file_id'] ?? 0), 'password' => $in['password'] ?? '', 'old_password' => $in['old_password'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '密码设置成功']);
        case 'get_description': {
            $res = $drive->fileGetDescription(['file_id' => (int) ($in['file_id'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'description' => $res['description']]);
        }
        case 'set_description':
            $drive->fileSetDescription(['file_id' => (int) ($in['file_id'] ?? 0), 'description' => $in['description'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '保存成功']);
        case 'batch_rename': {
            $res = $drive->fileBatchRename(['file_ids' => $in['file_ids'] ?? [], 'pattern' => $in['pattern'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '成功重命名 ' . (int) $res['renamed'] . ' 个文件']);
        }
        case 'batch_set_password': {
            $res = $drive->fileBatchSetPassword(['file_ids' => $in['file_ids'] ?? [], 'password' => $in['password'] ?? '']);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '批量设置成功', 'updated' => (int) $res['updated']]);
        }
        case 'batch_copy': {
            $res = $drive->fileBatchCopy(['file_ids' => $in['file_ids'] ?? [], 'target_folder_id' => (int) ($in['target_id'] ?? 0)]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '成功复制 ' . (int) $res['count'] . ' 个文件']);
        }
        case 'get_file_share_info':
            JsonResponse::send(['code' => ApiCode::OK->value, 'data' => $drive->fileShareGet(['file_id' => (int) ($in['file_id'] ?? 0)])]);
        case 'set_file_share': {
            $res = $drive->fileShareSet([
                'file_id' => (int) ($in['file_id'] ?? 0),
                'share_type' => $in['share_type'] ?? 0,
                'share_notice' => $in['share_notice'] ?? '',
                'direct_share_enabled' => array_key_exists('direct_share_enabled', $in) ? (int) $in['direct_share_enabled'] : 0,
                'normal_share_enabled' => array_key_exists('normal_share_enabled', $in) ? (int) $in['normal_share_enabled'] : 0,
                'expiry' => trim((string) ($in['share_expiry'] ?? 'keep')),
            ]);
            JsonResponse::send(['code' => ApiCode::OK->value, 'msg' => '保存成功', 'data' => $res]);
        }
        case 'transfer_preview':
            JsonResponse::send(array_merge(['code' => ApiCode::OK->value], $drive->transferPreview(['url' => $in['url'] ?? ''])));
        case 'transfer':
            JsonResponse::send(array_merge(['code' => ApiCode::OK->value, 'msg' => '转存成功'], $drive->transfer([
                'url' => $in['url'] ?? '',
                'password' => $in['password'] ?? '',
                'target_folder_id' => (int) ($in['target_folder'] ?? 0),
            ])));
        case 'list':
            JsonResponse::send(array_merge(['code' => ApiCode::OK->value], $drive->legacyWebList((int) ($in['parent_id'] ?? 0), trim((string) ($in['kw'] ?? '')))));
        default:
            ApiHelper::fail('未知操作', ApiCode::INVALID_PARAM->value);
    }
} catch (CloudApiException $e) {
    JsonResponse::error($e->getMessage(), (int) $e->getCode() ?: ApiCode::ERROR->value);
} catch (Throwable) {
    JsonResponse::error('服务器内部错误，请稍后重试', ApiCode::INTERNAL_ERROR->value);
}
