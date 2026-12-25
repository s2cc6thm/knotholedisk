<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Core\ApiCode;

final class FileShareService
{
    private const EXPIRY_PERMANENT = 'permanent';
    private const EXPIRY_7D = '7d';
    private const EXPIRY_30D = '30d';
    private const EXPIRY_KEEP = 'keep';

    public function __construct(
        private FolderRepository $folders,
        private FileWriteRepository $writes
    ) {
    }

    public function fileShareInfo(array $file, string $base): array
    {
        $shareKey = (string) ($file['share_key'] ?? '');
        $direct = array_key_exists('direct_share_enabled', $file) ? intval($file['direct_share_enabled']) : 0;
        $normal = array_key_exists('normal_share_enabled', $file) ? intval($file['normal_share_enabled']) : 0;
        $expiresAt = !empty($file['share_expires_at']) ? (string) $file['share_expires_at'] : null;
        $expired = FileSharePolicy::isExpired(['share_expires_at' => $expiresAt]);
        return [
            'share_key' => $shareKey !== '' ? $shareKey : null,
            'share_type' => intval($file['share_type'] ?? 0),
            'share_notice' => (string) ($file['share_notice'] ?? ''),
            'direct_share_enabled' => $direct,
            'normal_share_enabled' => $normal,
            'share_expires_at' => $expiresAt,
            'share_expired' => $expired,
            'share_count' => intval($file['share_count'] ?? 0),
            'share_link' => ($shareKey !== '' && $normal === 1 && !$expired)
                ? $base . 'share.php?key=' . rawurlencode($shareKey)
                : null,
        ];
    }

    public function updateFileShare(array $file, array $input): array
    {
        $shareTypeRaw = $input['share_type'] ?? ($file['share_type'] ?? 0);
        $shareType = is_scalar($shareTypeRaw) && (int) $shareTypeRaw ? 1 : 0;
        $noticeRaw = $input['share_notice'] ?? ($file['share_notice'] ?? '');
        $notice = is_scalar($noticeRaw) ? trim((string) $noticeRaw) : (string) ($file['share_notice'] ?? '');
        if (strlen($notice) > FileLimits::SHARE_NOTICE_MAX_LENGTH) {
            ApiHelper::fail('公告内容过长', ApiCode::INVALID_PARAM->value);
        }
        $direct = array_key_exists('direct_share_enabled', $input)
            ? ((int) $input['direct_share_enabled'] ? 1 : 0)
            : intval($file['direct_share_enabled'] ?? 0);
        $normal = array_key_exists('normal_share_enabled', $input)
            ? ((int) $input['normal_share_enabled'] ? 1 : 0)
            : intval($file['normal_share_enabled'] ?? 0);
        $expiryRaw = array_key_exists('expiry', $input) ? $input['expiry'] : ($input['share_expiry'] ?? self::EXPIRY_KEEP);
        $expiry = is_scalar($expiryRaw) ? trim((string) $expiryRaw) : self::EXPIRY_KEEP;
        if ($expiry === '') {
            $expiry = self::EXPIRY_KEEP;
        }
        $expiresAt = !empty($file['share_expires_at']) ? (string) $file['share_expires_at'] : null;
        if ($expiry === self::EXPIRY_PERMANENT) {
            $expiresAt = null;
        } elseif ($expiry === self::EXPIRY_7D) {
            $expiresAt = date('Y-m-d H:i:s', time() + FileLimits::SHARE_EXPIRY_7D_SECONDS);
        } elseif ($expiry === self::EXPIRY_30D) {
            $expiresAt = date('Y-m-d H:i:s', time() + FileLimits::SHARE_EXPIRY_30D_SECONDS);
        } elseif ($expiry !== self::EXPIRY_KEEP) {
            ApiHelper::fail('expiry 仅支持 permanent、7d、30d', ApiCode::INVALID_PARAM->value);
        }
        $shareKey = !empty($file['share_key'])
            ? (string) $file['share_key']
            : ($normal === 1 ? bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES)) : null);
        $ok = $this->writes->updateShare(intval($file['id']), intval($file['uid'] ?? 0), [
            'share_key' => $shareKey,
            'share_type' => $shareType,
            'share_notice' => $notice === '' ? null : $notice,
            'direct_share_enabled' => $direct,
            'normal_share_enabled' => $normal,
            'share_expires_at' => $expiresAt,
        ]);
        if ($ok === false) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        $file['share_key'] = $shareKey;
        $file['share_type'] = $shareType;
        $file['share_notice'] = $notice;
        $file['direct_share_enabled'] = $direct;
        $file['normal_share_enabled'] = $normal;
        $file['share_expires_at'] = $expiresAt;
        return $file;
    }

    public function revokeFileShare(array $file): bool
    {
        return $this->writes->revokeShare(intval($file['id']), intval($file['uid'] ?? 0));
    }

    public function ensureFolderShareKey(array $folder): array
    {
        if (!empty($folder['share_key'])) {
            return $folder;
        }
        $key = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
        $this->folders->updateShareKey(intval($folder['folder_id']), intval($folder['uid']), $key);
        $folder['share_key'] = $key;
        return $folder;
    }

    public function updateFolderShare(array $folder, array $input): array
    {
        $folderId = intval($folder['folder_id']);
        $uid = intval($folder['uid']);
        $needPwd = array_key_exists('share_need_pwd', $input)
            ? ((int) $input['share_need_pwd'] ? 1 : 0)
            : intval($folder['share_need_pwd'] ?? 0);
        $sharePwdRaw = array_key_exists('share_pwd', $input) ? $input['share_pwd'] : ($folder['share_pwd'] ?? '');
        $sharePwd = is_scalar($sharePwdRaw) ? trim((string) $sharePwdRaw) : '';
        $noticeRaw = array_key_exists('share_notice', $input) ? $input['share_notice'] : ($folder['share_notice'] ?? '');
        $notice = is_scalar($noticeRaw) ? trim((string) $noticeRaw) : (string) ($folder['share_notice'] ?? '');
        if ($needPwd === 1 && $sharePwd === '') {
            ApiHelper::fail('开启访问密码时必须填写 share_pwd', ApiCode::INVALID_PARAM->value);
        }
        if (strlen($sharePwd) > FileLimits::PASSWORD_MAX_LENGTH) {
            ApiHelper::fail('访问密码长度不能超过 64', ApiCode::INVALID_PARAM->value);
        }
        if (strlen($notice) > FileLimits::SHARE_NOTICE_MAX_LENGTH) {
            ApiHelper::fail('公告内容过长', ApiCode::INVALID_PARAM->value);
        }
        $key = !empty($folder['share_key'])
            ? (string) $folder['share_key']
            : bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
        $ok = $this->folders->updateShare($folderId, $uid, [
            'share_key' => $key,
            'share_need_pwd' => $needPwd,
            'share_pwd' => $needPwd === 1 ? $sharePwd : null,
            'share_notice' => $notice === '' ? null : $notice,
        ]);
        if ($ok === false) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        $folder['share_key'] = $key;
        $folder['share_need_pwd'] = $needPwd;
        $folder['share_pwd'] = $needPwd === 1 ? $sharePwd : '';
        $folder['share_notice'] = $notice;
        return $folder;
    }
}
