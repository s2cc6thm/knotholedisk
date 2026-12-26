<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Api\ApiHelper;
use KnotholeDisk\Core\ApiCode;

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

    public function buildFileShareInfo(FileRecord $record, string $base): FileShareInfo
    {
        $expired = FileSharePolicy::isExpired($record);
        $normalActive = FileSharePolicy::isNormalEnabled($record);
        $shareKey = $normalActive ? $record->shareKey : null;
        $shareLink = ($normalActive && $shareKey !== null)
            ? $base . 'share.php?key=' . rawurlencode($shareKey)
            : null;

        return new FileShareInfo(
            shareKey: $shareKey,
            shareType: $record->shareType,
            shareNotice: $record->shareNotice,
            directShareEnabled: $record->directShareEnabled,
            normalShareEnabled: $record->normalShareEnabled,
            shareExpiresAt: $record->shareExpiresAt,
            shareExpired: $expired,
            shareCount: $record->shareCount,
            shareLink: $shareLink
        );
    }

    public function fileShareInfo(FileRecord $file, string $base): array
    {
        return $this->buildFileShareInfo($file, $base)->toArray();
    }

    public function updateFileShare(FileRecord $file, FileShareUpdate $input): FileRecord
    {
        $shareType = $input->shareType !== null ? ($input->shareType ? 1 : 0) : $file->shareType;
        $notice = $input->shareNotice ?? $file->shareNotice;
        if (strlen($notice) > FileLimits::SHARE_NOTICE_MAX_LENGTH) {
            ApiHelper::fail('公告内容过长', ApiCode::INVALID_PARAM->value);
        }
        $direct = $input->directShareEnabled !== null ? ($input->directShareEnabled ? 1 : 0) : $file->directShareEnabled;
        $normal = $input->normalShareEnabled !== null ? ($input->normalShareEnabled ? 1 : 0) : $file->normalShareEnabled;
        $expiresAt = $file->shareExpiresAt;
        if ($input->expiry === self::EXPIRY_PERMANENT) {
            $expiresAt = null;
        } elseif ($input->expiry === self::EXPIRY_7D) {
            $expiresAt = date('Y-m-d H:i:s', time() + FileLimits::SHARE_EXPIRY_7D_SECONDS);
        } elseif ($input->expiry === self::EXPIRY_30D) {
            $expiresAt = date('Y-m-d H:i:s', time() + FileLimits::SHARE_EXPIRY_30D_SECONDS);
        } elseif ($input->expiry !== self::EXPIRY_KEEP) {
            ApiHelper::fail('expiry 仅支持 permanent、7d、30d', ApiCode::INVALID_PARAM->value);
        }
        if ($direct === 0 && $normal === 0) {
            $expiresAt = null;
        }
        $shareKey = $normal === 1
            ? ($file->normalShareEnabled === 1 && $file->shareKey !== null
                ? $file->shareKey
                : bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES)))
            : null;
        $ok = $this->writes->updateShare($file->id, $file->uid, [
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
        return FileRecord::fromRow(array_merge($file->toRow(), [
            'share_key' => $shareKey,
            'share_type' => $shareType,
            'share_notice' => $notice,
            'direct_share_enabled' => $direct,
            'normal_share_enabled' => $normal,
            'share_expires_at' => $expiresAt,
        ]));
    }

    public function revokeFileShare(FileRecord $file): bool
    {
        return $this->writes->revokeShare($file->id, $file->uid);
    }

    public function ensureFolderShareKey(FolderRecord $folder): FolderRecord
    {
        if ($folder->shareKey !== null) {
            return $folder;
        }
        $key = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
        $this->folders->updateShareKey($folder->folderId, $folder->uid, $key);
        return FolderRecord::fromRow(array_merge($folder->toRow(), ['share_key' => $key]));
    }

    public function updateFolderShare(FolderRecord $folder, FileShareUpdate $input): FolderRecord
    {
        $folderId = $folder->folderId;
        $uid = $folder->uid;
        $needPwd = $input->shareNeedPwd !== null ? ($input->shareNeedPwd ? 1 : 0) : $folder->shareNeedPwd;
        $sharePwd = $input->sharePwd ?? $folder->sharePwd;
        $notice = $input->shareNotice ?? $folder->shareNotice;
        if ($needPwd === 1 && $sharePwd === '') {
            ApiHelper::fail('开启访问密码时必须填写 share_pwd', ApiCode::INVALID_PARAM->value);
        }
        if (strlen($sharePwd) > FileLimits::PASSWORD_MAX_LENGTH) {
            ApiHelper::fail('访问密码长度不能超过 64', ApiCode::INVALID_PARAM->value);
        }
        if (strlen($notice) > FileLimits::SHARE_NOTICE_MAX_LENGTH) {
            ApiHelper::fail('公告内容过长', ApiCode::INVALID_PARAM->value);
        }
        $key = $folder->shareKey ?? bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
        $storedPwd = $needPwd === 1 ? $sharePwd : '';
        $ok = $this->folders->updateShare($folderId, $uid, [
            'share_key' => $key,
            'share_need_pwd' => $needPwd,
            'share_pwd' => $needPwd === 1 ? $sharePwd : null,
            'share_notice' => $notice === '' ? null : $notice,
        ]);
        if ($ok === false) {
            ApiHelper::fail('保存失败', ApiCode::INTERNAL_ERROR->value);
        }
        return FolderRecord::fromRow(array_merge($folder->toRow(), [
            'share_key' => $key,
            'share_need_pwd' => $needPwd,
            'share_pwd' => $storedPwd,
            'share_notice' => $notice,
        ]));
    }
}
