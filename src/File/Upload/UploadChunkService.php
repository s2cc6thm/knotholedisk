<?php

declare(strict_types=1);

/* 上传传输阶段服务：初始化直传/分片会话、落盘分片并在大小与 MD5 校验通过后写入存储。 */

namespace RainbowDrive\File\Upload;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\UploadSession;
use RainbowDrive\File\UploadSessionStore;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\Upload\UploadPartInput;

final class UploadChunkService
{
    /**
     * @param array<string, mixed> $conf
     */
    public function __construct(
        private UploadSessionStore $sessions,
        private StorageInterface $stor,
        private array $conf
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function initiateTransfer(UploadSession $draft, string $uniqueName): array
    {
        $limitSize = (int) ($this->conf['upload_size'] ?? 0);
        if (StorageFactory::isCloud($this->conf) && (int) ($this->conf['uploadfile_type'] ?? 0) === 1) {
            $param = $this->stor->getUploadParam($draft->hash, $uniqueName, $limitSize * FileLimits::MEGABYTE_BYTES);
            if (!$param) {
                Logger::error('Storage upload param failed: ' . $this->stor->errmsg());
                throw new BusinessException('获取上传参数失败，请稍后重试');
            }
            $this->sessions->save(new UploadSession(
                name: $uniqueName,
                hash: $draft->hash,
                size: $draft->size,
                ext: $draft->ext,
                hide: $draft->hide,
                pwd: $draft->pwd,
                folderId: $draft->folderId,
                chunks: 1
            ));
            return [
                'code' => ApiCode::OK->value,
                'third' => true,
                'hash' => $draft->hash,
                'url' => $param['url'],
                'post' => $param['post'],
            ];
        }

        $chunks = max(1, (int) ceil($draft->size / FileLimits::UPLOAD_CHUNK_BYTES));
        $this->sessions->save(new UploadSession(
            name: $uniqueName,
            hash: $draft->hash,
            size: $draft->size,
            ext: $draft->ext,
            hide: $draft->hide,
            pwd: $draft->pwd,
            folderId: $draft->folderId,
            chunks: $chunks
        ));
        return [
            'code' => ApiCode::OK->value,
            'third' => false,
            'hash' => $draft->hash,
            'chunksize' => FileLimits::UPLOAD_CHUNK_BYTES,
            'chunks' => $chunks,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function uploadPart(UploadPartInput $input): array
    {
        if ($input->file === null) {
            throw new BusinessException('请选择文件');
        }
        $chunk = $input->chunk;
        $hash = trim($input->hash);
        $uploadSession = $this->sessions->load($hash);
        if ($uploadSession === null) {
            throw new BusinessException('参数校验失败，请刷新页面重试');
        }
        UploadPayloadValidator::assertValidHash($hash);

        $tempFile = $input->file->tmpName;
        if ($uploadSession->chunks > 1) {
            $partFile = sys_get_temp_dir() . '/' . $hash . '.part' . $chunk;
            if (!move_uploaded_file($tempFile, $partFile)) {
                throw new BusinessException("文件第{$chunk}分块上传失败");
            }
            if ($uploadSession->chunks === $chunk) {
                $savePathTemp = FileDelivery::filePartMerge($hash, $uploadSession->chunks);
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
