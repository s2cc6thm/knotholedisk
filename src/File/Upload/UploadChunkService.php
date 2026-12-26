<?php

declare(strict_types=1);

namespace KnotholeDisk\File\Upload;

use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\UploadSession;
use KnotholeDisk\File\UploadSessionStore;
use KnotholeDisk\Storage\StorageFactory;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\User\Upload\UploadPartInput;

final class UploadChunkService
{

    public function __construct(
        private UploadSessionStore $sessions,
        private StorageInterface $stor,
        private array $conf
    ) {
    }

    public function initiateTransfer(UploadSession $draft, string $uniqueName): array
    {
        $uploadId = bin2hex(random_bytes(16));
        $limitSize = (int) ($this->conf['upload_size'] ?? 0);
        if (StorageFactory::isCloud($this->conf) && (int) ($this->conf['uploadfile_type'] ?? 0) === 1) {
            $param = $this->stor->getUploadParam($draft->hash, $uniqueName, $limitSize * FileLimits::MEGABYTE_BYTES);
            if (!$param) {
                Logger::error('Storage upload param failed: ' . $this->stor->errmsg());
                throw new BusinessException('获取上传参数失败，请稍后重试');
            }
            $this->sessions->save((new UploadSession(
                name: $uniqueName,
                hash: $draft->hash,
                size: $draft->size,
                ext: $draft->ext,
                hide: $draft->hide,
                pwd: $draft->pwd,
                folderId: $draft->folderId,
                chunks: 1
            ))->withUploadId($uploadId));
            return [
                'code' => ApiCode::OK->value,
                'third' => true,
                'hash' => $draft->hash,
                'upload_id' => $uploadId,
                'url' => $param['url'],
                'post' => $param['post'],
            ];
        }

        $chunks = max(1, (int) ceil($draft->size / FileLimits::UPLOAD_CHUNK_BYTES));
        $this->sessions->save((new UploadSession(
            name: $uniqueName,
            hash: $draft->hash,
            size: $draft->size,
            ext: $draft->ext,
            hide: $draft->hide,
            pwd: $draft->pwd,
            folderId: $draft->folderId,
            chunks: $chunks
        ))->withUploadId($uploadId));
        return [
            'code' => ApiCode::OK->value,
            'third' => false,
            'hash' => $draft->hash,
            'upload_id' => $uploadId,
            'chunksize' => FileLimits::UPLOAD_CHUNK_BYTES,
            'chunks' => $chunks,
        ];
    }

    public function uploadPart(UploadPartInput $input): array
    {
        if ($input->file === null) {
            throw new BusinessException('请选择文件');
        }
        $chunk = $input->chunk;
        $requestHash = trim($input->hash);
        $key = trim($input->uploadId) !== '' ? trim($input->uploadId) : $requestHash;
        $uploadSession = $this->sessions->load($key);
        if ($uploadSession === null
            || ($requestHash !== '' && strtolower($requestHash) !== strtolower($uploadSession->hash))
        ) {
            throw new BusinessException('参数校验失败，请刷新页面重试');
        }
        $hash = $uploadSession->hash;
        UploadPayloadValidator::assertValidHash($hash);

        $tempFile = $input->file->tmpName;
        if ($uploadSession->chunks > 1) {
            $partFile = sys_get_temp_dir() . '/'
                . ($uploadSession->uploadId !== '' ? $uploadSession->uploadId . '_' : '')
                . $hash . '.part' . $chunk;
            if (!move_uploaded_file($tempFile, $partFile)) {
                throw new BusinessException("文件第{$chunk}分块上传失败");
            }
            if ($uploadSession->chunks === $chunk) {
                $savePathTemp = FileDelivery::filePartMerge($hash, $uploadSession->chunks, $uploadSession->uploadId);
                if (!$this->stor->savefile($hash, $savePathTemp, FileFormatter::minetype($uploadSession->ext))) {
                    Logger::error('Storage save failed: ' . $this->stor->errmsg());
                    throw new BusinessException('文件保存失败，请稍后重试');
                }
                return ['code' => ApiCode::OK->value, 'chunk' => $chunk, 'completed' => true];
            }
            return ['code' => ApiCode::OK->value, 'chunk' => $chunk];
        }

        $realSize = @filesize($tempFile);
        if ($realSize === false || (int) $realSize !== $uploadSession->size) {
            throw new BusinessException('文件大小校验失败');
        }
        $realHash = @md5_file($tempFile);
        if (!is_string($realHash) || strtolower($realHash) !== strtolower($hash)) {
            throw new BusinessException('文件MD5校验失败');
        }
        if (!$this->stor->upload($hash, $tempFile, FileFormatter::minetype($uploadSession->ext))) {
            Logger::error('Storage upload failed: ' . $this->stor->errmsg());
            throw new BusinessException('文件上传失败，请稍后重试');
        }
        return ['code' => ApiCode::OK->value, 'completed' => true];
    }
}
