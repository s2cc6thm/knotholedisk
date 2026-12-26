<?php

declare(strict_types=1);

namespace KnotholeDisk\File\Upload;

use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\UploadPolicy;
use KnotholeDisk\File\UploadSession;
use KnotholeDisk\User\Upload\UploadPrecheckInput;

final class UploadPayloadValidator
{
    private const HASH_PATTERN = '/^[0-9a-z]{32}$/i';

    public function __construct(
        private UploadPolicy $policy,
        private array $conf
    ) {
    }

    public static function assertValidHash(string $hash): void
    {
        if (preg_match(self::HASH_PATTERN, $hash) !== 1) {
            throw new BusinessException('Hash格式错误');
        }
    }

    public function validatePrecheck(UploadPrecheckInput $input): UploadSession
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $input->name));
        $hash = trim($input->hash);
        $size = $input->size;
        $hide = $input->show === 1 ? 0 : 1;
        $rawPwd = $input->isPwd === 1 ? trim($input->pwd) : '';
        $folderId = $input->folderId;

        $this->policy->assertFolderWritable($folderId);
        if ($name === '') {
            throw new BusinessException('文件名不能为空');
        }
        self::assertValidHash($hash);
        if ($rawPwd !== '' && preg_match('/^[a-zA-Z0-9]+$/', $rawPwd) !== 1) {
            throw new BusinessException('文件密码只能为字母和数字');
        }

        $pwd = $rawPwd !== '' ? FilePasswordService::hashForStorage($rawPwd) : null;
        $ext = FileDelivery::getFileExt($name);
        $this->policy->assertFileAllowed($name, $ext);

        $limitSize = (int) ($this->conf['upload_size'] ?? 0);
        if ($limitSize > 0 && $size > $limitSize * FileLimits::MEGABYTE_BYTES) {
            throw new BusinessException("上传文件大小限制{$limitSize}MB");
        }
        $this->policy->assertDailyLimit();

        return new UploadSession(
            name: $name,
            hash: $hash,
            size: $size,
            ext: $ext,
            hide: $hide,
            pwd: $pwd,
            folderId: $folderId,
            chunks: 1
        );
    }
}
