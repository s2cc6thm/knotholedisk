<?php
if (!defined('IN_CRONLITE')) exit();
require_once SYSTEM_ROOT . 'api_lib.php';

function ajax_drive_out(array $payload): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$in = array_merge($_GET, $_POST);
$driveAct = (string)($in['act'] ?? '');
$siteBase = function_exists('marketplace_base_url') ? marketplace_base_url() : (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . '/';

function ajax_drive_guest_owns(array $row): bool
{
    $id = intval($row['id'] ?? 0);
    $token = function_exists('get_guest_token') ? get_guest_token() : '';
    if (!empty($row['guest_token']) && $token !== '' && hash_equals((string)$row['guest_token'], (string)$token)) return true;
    if (in_array($id, get_guest_file_ids(), true)) return true;
    $sessionIds = isset($_SESSION['fileids']) && is_array($_SESSION['fileids']) ? $_SESSION['fileids'] : [];
    return in_array($id, $sessionIds, true);
}

function ajax_drive_guest_file($db, int $id): array
{
    $row = $db->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=0 AND lifecycle_status='active' LIMIT 1", [':id' => $id]);
    if (!$row || !ajax_drive_guest_owns($row)) cloud_api_fail('文件不存在或无权限', -6);
    return $row;
}

function ajax_drive_guest_file_data(array $row, string $base): array
{
    $shareKey = (string)($row['share_key'] ?? '');
    $direct = array_key_exists('direct_share_enabled', $row) ? intval($row['direct_share_enabled']) : 0;
    $normal = array_key_exists('normal_share_enabled', $row) ? intval($row['normal_share_enabled']) : 0;
    $expiresAt = !empty($row['share_expires_at']) ? (string)$row['share_expires_at'] : null;
    $expired = $expiresAt !== null && strtotime($expiresAt) <= time();
    return [
        'file_id' => intval($row['id']),
        'name' => (string)$row['name'],
        'share_key' => $shareKey !== '' ? $shareKey : null,
        'share_type' => intval($row['share_type'] ?? 0),
        'share_notice' => (string)($row['share_notice'] ?? ''),
        'direct_share_enabled' => $direct,
        'normal_share_enabled' => $normal,
        'share_expires_at' => $expiresAt,
        'share_expired' => $expired,
        'share_link' => ($shareKey !== '' && $normal === 1 && !$expired) ? $base . 'share.php?key=' . rawurlencode($shareKey) : null,
        'direct_link' => $base . 'file.php?hash=' . rawurlencode((string)$row['hash']),
    ];
}

function ajax_drive_guest_verify_pwd(string $input, string $stored): bool
{
    if ($stored === '') return true;
    $info = password_get_info($stored);
    if (intval($info['algo'] ?? 0) !== 0) return password_verify($input, $stored);
    return hash_equals($stored, $input);
}

try {
    if (!$islogin2) {
        file_share_install_schema();
        switch ($driveAct) {
            case 'list': {
                $parentId = max(0, intval($in['parent_id'] ?? 0));
                $kw = trim((string)($in['kw'] ?? ''));
                $guestToken = get_guest_token();
                $ids = array_values(array_unique(array_merge(get_guest_file_ids(), isset($_SESSION['fileids']) && is_array($_SESSION['fileids']) ? $_SESSION['fileids'] : [])));
                $where = "uid=0 AND lifecycle_status='active'";
                $bind = [];
                if ($guestToken !== '') {
                    $where .= " AND guest_token=:token";
                    $bind[':token'] = $guestToken;
                } elseif ($ids) {
                    $marks = [];
                    foreach ($ids as $i => $fid) { $marks[] = ':id' . $i; $bind[':id' . $i] = intval($fid); }
                    $where .= " AND id IN (" . implode(',', $marks) . ")";
                } else {
                    $where .= " AND 1=0";
                }
                if ($kw !== '') {
                    $where .= " AND name LIKE :kw";
                    $bind[':kw'] = '%' . $kw . '%';
                    $files = $DB->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY id DESC", $bind);
                } else {
                    $where .= " AND folder_id=:pid";
                    $bind[':pid'] = $parentId;
                    $files = $DB->getAll("SELECT * FROM pre_file WHERE {$where} ORDER BY id DESC", $bind);
                }
                ajax_drive_out(['code' => 0, 'folders' => [], 'files' => $files ?: [], 'path' => [], 'quota' => ['code' => 0]]);
            }
            case 'rename_file': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                $newName = trim((string)($in['new_name'] ?? ''));
                if ($newName === '' || preg_match('/[\\\\\/:*?"<>|]/', $newName)) cloud_api_fail('名称不合法', -2);
                $ext = get_file_ext($newName);
                if ($ext === '' && !empty($file['type'])) $newName .= '.' . $file['type'];
                $DB->exec("UPDATE pre_file SET name=:name WHERE id=:id", [':name' => $newName, ':id' => intval($file['id'])]);
                ajax_drive_out(['code' => 0, 'msg' => '重命名成功']);
            }
            case 'get_password': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                $pwd = (string)($file['pwd'] ?? '');
                $info = password_get_info($pwd);
                if ($pwd !== '' && intval($info['algo'] ?? 0) !== 0) $pwd = '';
                ajax_drive_out(['code' => 0, 'password' => $pwd]);
            }
            case 'set_password': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                $old = (string)($in['old_password'] ?? '');
                if (!empty($file['pwd']) && !ajax_drive_guest_verify_pwd($old, (string)$file['pwd'])) cloud_api_fail('原密码错误', -1);
                $new = trim((string)($in['password'] ?? ''));
                if ($new !== '' && (strlen($new) < 4 || strlen($new) > 64)) cloud_api_fail('密码长度需在 4-64 位之间', -2);
                $DB->exec("UPDATE pre_file SET pwd=:pwd WHERE id=:id", [':pwd' => $new === '' ? null : $new, ':id' => intval($file['id'])]);
                ajax_drive_out(['code' => 0, 'msg' => '密码设置成功']);
            }
            case 'get_description': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                ajax_drive_out(['code' => 0, 'description' => (string)($file['description'] ?? '')]);
            }
            case 'set_description': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                $desc = trim((string)($in['description'] ?? ''));
                if (strlen($desc) > 50000) cloud_api_fail('说明内容过长', -2);
                $DB->exec("UPDATE pre_file SET description=:description WHERE id=:id", [':description' => $desc === '' ? null : $desc, ':id' => intval($file['id'])]);
                ajax_drive_out(['code' => 0, 'msg' => '保存成功']);
            }
            case 'get_file_share_info': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                ajax_drive_out(['code' => 0, 'data' => ajax_drive_guest_file_data($file, $siteBase)]);
            }
            case 'set_file_share': {
                $file = ajax_drive_guest_file($DB, intval($in['file_id'] ?? 0));
                $shareType = intval($in['share_type'] ?? ($file['share_type'] ?? 0)) ? 1 : 0;
                $notice = trim((string)($in['share_notice'] ?? ($file['share_notice'] ?? '')));
                if (strlen($notice) > 20000) cloud_api_fail('公告内容过长', -2);
                $direct = array_key_exists('direct_share_enabled', $in) ? (intval($in['direct_share_enabled']) ? 1 : 0) : intval($file['direct_share_enabled'] ?? 0);
                $normal = array_key_exists('normal_share_enabled', $in) ? (intval($in['normal_share_enabled']) ? 1 : 0) : intval($file['normal_share_enabled'] ?? 0);
                $expiresAt = !empty($file['share_expires_at']) ? $file['share_expires_at'] : null;
                $expiry = trim((string)($in['share_expiry'] ?? 'keep'));
                if ($expiry === 'permanent') $expiresAt = null;
                elseif ($expiry === '7d') $expiresAt = date('Y-m-d H:i:s', time() + 7 * 86400);
                elseif ($expiry === '30d') $expiresAt = date('Y-m-d H:i:s', time() + 30 * 86400);
                $shareKey = !empty($file['share_key']) ? (string)$file['share_key'] : ($normal === 1 ? substr(md5(uniqid('guest', true) . random_int(1, 999999)), 0, 16) : null);
                $DB->exec("UPDATE pre_file SET share_key=:k, share_type=:type, share_notice=:notice, direct_share_enabled=:direct, normal_share_enabled=:normal, share_expires_at=:expires WHERE id=:id", [
                    ':k' => $shareKey,
                    ':type' => $shareType,
                    ':notice' => $notice === '' ? null : $notice,
                    ':direct' => $direct,
                    ':normal' => $normal,
                    ':expires' => $expiresAt,
                    ':id' => intval($file['id']),
                ]);
                $file['share_key'] = $shareKey;
                $file['share_type'] = $shareType;
                $file['share_notice'] = $notice;
                $file['direct_share_enabled'] = $direct;
                $file['normal_share_enabled'] = $normal;
                $file['share_expires_at'] = $expiresAt;
                ajax_drive_out(['code' => 0, 'msg' => '保存成功', 'data' => ajax_drive_guest_file_data($file, $siteBase)]);
            }
            case 'batch_delete': {
                $fileIds = isset($in['file_ids']) && is_array($in['file_ids']) ? $in['file_ids'] : [];
                $success = 0;
                $fail = 0;
                foreach ($fileIds as $fid) {
                    $row = $DB->getRow("SELECT * FROM pre_file WHERE id=:id AND uid=0 AND lifecycle_status='active' LIMIT 1", [':id' => intval($fid)]);
                    if (!$row || !ajax_drive_guest_owns($row)) {
                        $fail++;
                        continue;
                    }
                    if ($DB->exec("DELETE FROM pre_file WHERE id=:id", [':id' => intval($row['id'])]) !== false) {
                        if (function_exists('blob_delete_physical_if_unreferenced')) blob_delete_physical_if_unreferenced((string)$row['hash']);
                        $success++;
                    } else {
                        $fail++;
                    }
                }
                ajax_drive_out(['code' => 0, 'msg' => '成功删除 ' . $success . ' 项，失败 ' . $fail . ' 项']);
            }
            default:
                cloud_api_fail('请先登录', -3);
        }
    }

    $drive = new CloudApiDrive($DB, (int)$uid, $conf, is_array($userrow ?? null) ? $userrow : null);
    switch ($driveAct) {
        case 'create': {
            $res = $drive->folderCreate(['name' => $in['name'] ?? '', 'parent_id' => intval($in['parent_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'msg' => '创建成功', 'folder_id' => intval($res['folder_id'])]);
        }
        case 'rename': {
            $drive->folderRename(['folder_id' => intval($in['folder_id'] ?? 0), 'new_name' => $in['new_name'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '重命名成功']);
        }
        case 'delete': {
            $res = $drive->folderDelete(['folder_id' => intval($in['folder_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'msg' => '删除成功', 'deleted_files' => $res['deleted_files'], 'deleted_folders' => $res['deleted_folders']]);
        }
        case 'batch_delete': {
            $res = $drive->fileBatchDelete(['file_ids' => $in['file_ids'] ?? [], 'folder_ids' => $in['folder_ids'] ?? []]);
            $success = intval($res['deleted_files']) + intval($res['deleted_folders']);
            ajax_drive_out(['code' => 0, 'msg' => '成功删除 ' . $success . ' 项，失败 ' . intval($res['failed']) . ' 项']);
        }
        case 'sort': {
            $drive->folderSort(['folder_id' => intval($in['folder_id'] ?? 0), 'sort' => intval($in['sort'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'msg' => '排序设置成功']);
        }
        case 'move': {
            $res = $drive->folderMove(['target_folder_id' => intval($in['target_id'] ?? 0), 'folder_ids' => $in['folder_ids'] ?? [], 'file_ids' => $in['file_ids'] ?? []]);
            ajax_drive_out(['code' => 0, 'msg' => '成功移动 ' . (intval($res['moved_folders']) + intval($res['moved_files'])) . ' 项']);
        }
        case 'get_share_info': {
            $res = $drive->folderShareGet(['folder_id' => intval($in['folder_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'data' => $res]);
        }
        case 'set_share': {
            $res = $drive->folderShareSet([
                'folder_id' => intval($in['folder_id'] ?? 0),
                'share_need_pwd' => intval($in['share_need_pwd'] ?? 0),
                'share_pwd' => $in['share_pwd'] ?? '',
                'share_notice' => $in['share_notice'] ?? '',
            ]);
            ajax_drive_out(['code' => 0, 'msg' => '保存成功', 'share_key' => $res['share_key']]);
        }
        case 'rename_file': {
            $drive->fileRename(['file_id' => intval($in['file_id'] ?? 0), 'new_name' => $in['new_name'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '重命名成功']);
        }
        case 'get_password': {
            $res = $drive->fileGetPassword(['file_id' => intval($in['file_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'password' => $res['password']]);
        }
        case 'set_password': {
            $drive->fileSetPassword(['file_id' => intval($in['file_id'] ?? 0), 'password' => $in['password'] ?? '', 'old_password' => $in['old_password'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '密码设置成功']);
        }
        case 'get_description': {
            $res = $drive->fileGetDescription(['file_id' => intval($in['file_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'description' => $res['description']]);
        }
        case 'set_description': {
            $drive->fileSetDescription(['file_id' => intval($in['file_id'] ?? 0), 'description' => $in['description'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '保存成功']);
        }
        case 'batch_rename': {
            $res = $drive->fileBatchRename(['file_ids' => $in['file_ids'] ?? [], 'pattern' => $in['pattern'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '成功重命名 ' . intval($res['renamed']) . ' 个文件']);
        }
        case 'batch_set_password': {
            $res = $drive->fileBatchSetPassword(['file_ids' => $in['file_ids'] ?? [], 'password' => $in['password'] ?? '']);
            ajax_drive_out(['code' => 0, 'msg' => '批量设置成功', 'updated' => intval($res['updated'])]);
        }
        case 'batch_copy': {
            $res = $drive->fileBatchCopy(['file_ids' => $in['file_ids'] ?? [], 'target_folder_id' => intval($in['target_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'msg' => '成功复制 ' . intval($res['count']) . ' 个文件']);
        }
        case 'get_file_share_info': {
            $res = $drive->fileShareGet(['file_id' => intval($in['file_id'] ?? 0)]);
            ajax_drive_out(['code' => 0, 'data' => $res]);
        }
        case 'set_file_share': {
            $expiry = trim((string)($in['share_expiry'] ?? 'keep'));
            $res = $drive->fileShareSet([
                'file_id' => intval($in['file_id'] ?? 0),
                'share_type' => $in['share_type'] ?? 0,
                'share_notice' => $in['share_notice'] ?? '',
                'direct_share_enabled' => array_key_exists('direct_share_enabled', $in) ? intval($in['direct_share_enabled']) : 0,
                'normal_share_enabled' => array_key_exists('normal_share_enabled', $in) ? intval($in['normal_share_enabled']) : 0,
                'expiry' => $expiry,
            ]);
            ajax_drive_out(['code' => 0, 'msg' => '保存成功', 'data' => $res]);
        }
        case 'transfer_preview': {
            $res = $drive->transferPreview(['url' => $in['url'] ?? '']);
            ajax_drive_out(array_merge(['code' => 0], $res));
        }
        case 'transfer': {
            $res = $drive->transfer([
                'url' => $in['url'] ?? '',
                'password' => $in['password'] ?? '',
                'target_folder_id' => intval($in['target_folder'] ?? 0),
            ]);
            ajax_drive_out(array_merge(['code' => 0, 'msg' => '转存成功'], $res));
        }
        case 'list': {
            $res = $drive->legacyWebList(intval($in['parent_id'] ?? 0), trim((string)($in['kw'] ?? '')));
            ajax_drive_out(array_merge(['code' => 0], $res));
        }
        default:
            cloud_api_fail('未知操作', -2);
    }
} catch (CloudApiException $e) {
    ajax_drive_out(['code' => intval($e->getCode()) ?: -1, 'msg' => $e->getMessage()]);
} catch (Throwable $e) {
    ajax_drive_out(['code' => -9, 'msg' => '服务器内部错误，请稍后重试']);
}
