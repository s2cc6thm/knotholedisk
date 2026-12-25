<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileNameHelper;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\QuotaService;

final class CloudApiUpload
{
    private const CHUNK_SIZE_BYTES = 8388608;
    private const TICKET_TTL = 7200;
    private const CODE_RATE_LIMIT = -7;
    private const CODE_STORAGE_FULL = -8;

    private array $userrow;

    public function __construct(
        private ConnectionInterface $db,
        private int $uid,
        private array $conf,
        private StorageInterface $stor,
        private CloudApiDrive $drive,
        ?array $userrow = null
    ) {
        $this->userrow = $userrow ?? [];
    }

    public function prepare(array $params): array
    {
        $name = $this->validateName(ApiHelper::text($params, 'name', ''));
        $hash = strtolower(ApiHelper::text($params, 'hash', ''));
        if (preg_match('/^[a-f0-9]{32}$/', $hash) !== 1) {
            ApiHelper::fail('hash 必须是 32 位 MD5 值', ApiCode::INVALID_PARAM->value);
        }
        if (!isset($params['size'])) {
            ApiHelper::fail('size 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $size = (int) $params['size'];
        if ($size < 0) {
            ApiHelper::fail('size 无效', ApiCode::INVALID_PARAM->value);
        }
        $folderId = max(0, ApiHelper::int($params, 'folder_id', 0));
        if ($folderId > 0) {
            $this->drive->assertFolder($folderId);
        }
        $hide = ApiHelper::int($params, 'hide', 0) ? 1 : 0;
        $password = isset($params['password']) && !is_array($params['password']) && !is_object($params['password'])
            ? trim((string) $params['password'])
            : '';
        if ($password !== '' && preg_match('/^[a-zA-Z0-9]{4,64}$/', $password) !== 1) {
            ApiHelper::fail('文件密码仅支持 4-64 位字母和数字', ApiCode::INVALID_PARAM->value);
        }
        $storedPassword = FilePasswordService::prepareStored($password);
        $ext = strtolower(FileDelivery::getFileExt($name));
        $this->checkFilePolicy($name, $ext);
        $limitMb = (int) ($this->conf['upload_size'] ?? 0);
        if ($limitMb > 0 && $size > $limitMb * 1048576) {
            ApiHelper::fail('上传文件大小限制为 ' . $limitMb . 'MB', ApiCode::ERROR->value);
        }
        $this->checkDailyLimit();

        $existing = $this->db->getRow('SELECT * FROM pre_file WHERE hash=:hash ORDER BY id ASC LIMIT 1', [':hash' => $hash]);
        if (is_array($existing)) {
            $existingSize = (int) $existing['size'];
            $existingType = (string) $existing['type'];
            $this->checkFilePolicy($name . '.' . $existingType, strtolower($existingType));
            if ($limitMb > 0 && $existingSize > $limitMb * 1048576) {
                ApiHelper::fail('上传文件大小限制为 ' . $limitMb . 'MB', ApiCode::ERROR->value);
            }
            $this->assertStorageRemaining($existingSize);
            $uniqueName = $this->drive->uniqueFileName($folderId, $name);
            $id = $this->drive->insertActiveFile($folderId, $uniqueName, $existingType, $existingSize, $hash, $hide, $storedPassword, true);
            $this->drive->applyContentReview($id, $hash, $existingType, $this->bypassLimits());
            $row = $this->db->getRow('SELECT * FROM pre_file WHERE id=:id LIMIT 1', [':id' => $id]);
            return ['mode' => 'instant', 'completed' => true, 'file' => $this->drive->formatFile(is_array($row) ? $row : [])];
        }

        $this->assertStorageRemaining($size);
        $chunks = $size === 0 ? 1 : max(1, (int) ceil($size / self::CHUNK_SIZE_BYTES));
        $payload = [
            'uid' => $this->uid,
            'hash' => $hash,
            'name' => $name,
            'size' => $size,
            'ext' => $ext,
            'hide' => $hide,
            'pwd' => $storedPassword,
            'folder_id' => $folderId,
            'chunks' => $chunks,
        ];
        if (StorageFactory::isCloud($this->conf) && (int) ($this->conf['uploadfile_type'] ?? 0) === 1) {
            $maxSize = $limitMb > 0 ? $limitMb * 1048576 : 0;
            $param = $this->stor->getUploadParam($hash, $name, $maxSize);
            if (!$param) {
                ApiHelper::fail('获取上传参数失败', ApiCode::INTERNAL_ERROR->value);
            }
            $payload['mode'] = 'third';
            return [
                'mode' => 'third',
                'completed' => false,
                'ticket' => CloudApiUploadTicket::issue($payload),
                'upload' => $param,
                'expires_in' => self::TICKET_TTL,
            ];
        }
        $payload['mode'] = 'multipart';
        return [
            'mode' => 'multipart',
            'completed' => false,
            'ticket' => CloudApiUploadTicket::issue($payload),
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'chunks' => $chunks,
            'expires_in' => self::TICKET_TTL,
        ];
    }

    public function part(array $params, array $files): array
    {
        $ticket = ApiHelper::text($params, 'ticket', '');
        $data = CloudApiUploadTicket::decode($ticket, $this->uid);
        if (($data['mode'] ?? '') !== 'multipart') {
            ApiHelper::fail('当前上传任务不是分块模式', ApiCode::INVALID_PARAM->value);
        }
        if (!isset($files['file']) || !is_array($files['file'])) {
            ApiHelper::fail('请选择要上传的文件分块', ApiCode::INVALID_PARAM->value);
        }
        $this->assertUploadedFile($files['file']);
        $chunk = ApiHelper::int($params, 'chunk', 0);
        $chunks = (int) ($data['chunks'] ?? 1);
        if ($chunk < 1 || $chunk > $chunks) {
            ApiHelper::fail('chunk 超出范围', ApiCode::INVALID_PARAM->value);
        }
        $hash = (string) $data['hash'];
        $size = (int) $data['size'];
        $ext = (string) $data['ext'];
        $tmp = (string) $files['file']['tmp_name'];

        if ($chunks > 1) {
            if (!move_uploaded_file($tmp, CloudApiUploadTicket::chunkPath($ticket, $chunk))) {
                ApiHelper::fail('分块保存失败', ApiCode::INTERNAL_ERROR->value);
            }
            if ($chunk < $chunks) {
                return ['chunk' => $chunk, 'completed' => false];
            }
            $merged = CloudApiUploadTicket::mergeAndVerify($ticket, $chunks, $size, $hash);
            if (!$this->stor->savefile($hash, $merged, FileFormatter::minetype($ext))) {
                @unlink($merged);
                ApiHelper::fail('文件保存失败', ApiCode::INTERNAL_ERROR->value);
            }
            return ['chunk' => $chunk, 'completed' => true];
        }

        if (filesize($tmp) !== $size) {
            ApiHelper::fail('文件大小校验失败', ApiCode::ERROR->value);
        }
        $tmpMd5 = md5_file($tmp);
        if (!is_string($tmpMd5) || !hash_equals($hash, $tmpMd5)) {
            ApiHelper::fail('文件 MD5 校验失败', ApiCode::ERROR->value);
        }
        if (!$this->stor->upload($hash, $tmp, FileFormatter::minetype($ext))) {
            ApiHelper::fail('文件上传失败', ApiCode::INTERNAL_ERROR->value);
        }
        return ['chunk' => $chunk, 'completed' => true];
    }

    public function complete(array $params): array
    {
        $data = CloudApiUploadTicket::decode(ApiHelper::text($params, 'ticket', ''), $this->uid);
        $hash = (string) $data['hash'];
        if (!$this->stor->exists($hash)) {
            ApiHelper::fail('文件尚未上传完成', ApiCode::ERROR->value);
        }
        $size = (int) $data['size'];
        $info = $this->stor->getinfo($hash);
        if (is_array($info) && isset($info['length']) && (int) $info['length'] !== $size) {
            ApiHelper::fail('文件大小校验失败', ApiCode::ERROR->value);
        }
        $folderId = (int) ($data['folder_id'] ?? 0);
        if ($folderId > 0) {
            $this->drive->assertFolder($folderId);
        }
        $this->assertStorageRemaining($size);
        $uniqueName = $this->drive->uniqueFileName($folderId, (string) $data['name']);
        $ext = (string) $data['ext'];
        $pwd = !empty($data['pwd']) ? (string) $data['pwd'] : null;
        $id = $this->drive->insertActiveFile($folderId, $uniqueName, $ext, $size, $hash, (int) ($data['hide'] ?? 0), $pwd, true);
        $this->drive->applyContentReview($id, $hash, $ext, $this->bypassLimits());
        $row = $this->db->getRow('SELECT * FROM pre_file WHERE id=:id LIMIT 1', [':id' => $id]);
        return ['file' => $this->drive->formatFile(is_array($row) ? $row : [])];
    }

    private function bypassLimits(): bool
    {
        return (int) ($this->userrow['level'] ?? 0) > 0;
    }

    private function assertStorageRemaining(int $addBytes): void
    {
        $res = (new QuotaService($this->db, $this->conf))->resourceInfo($this->uid);
        if (!is_array($res)) {
            ApiHelper::fail('用户不存在', ApiCode::NOT_FOUND->value);
        }
        $total = (int) ($res['storage_total'] ?? 0);
        $used = (int) ($res['storage_used'] ?? 0);
        if ($total > 0 && $used + $addBytes > $total) {
            ApiHelper::fail('存储空间不足', self::CODE_STORAGE_FULL);
        }
    }

    private function validateName(string $name): string
    {
        $trimmed = trim($name);
        if (!FileNameHelper::isValidName($trimmed) || preg_match('/[\x00-\x1F]/', $trimmed) === 1) {
            ApiHelper::fail('文件名包含非法字符或为空', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($trimmed, 'UTF-8') > 200) {
            ApiHelper::fail('文件名过长', ApiCode::INVALID_PARAM->value);
        }
        return $trimmed;
    }

    private function checkFilePolicy(string $name, string $ext): void
    {
        if ($this->bypassLimits()) {
            return;
        }
        if (!empty($this->conf['type_block']) && in_array($ext, explode('|', (string) $this->conf['type_block']), true)) {
            ApiHelper::fail('不支持上传该格式文件', ApiCode::ERROR->value);
        }
        if (!empty($this->conf['name_block'])) {
            foreach (explode('|', (string) $this->conf['name_block']) as $word) {
                if ($word !== '' && str_contains($name, $word)) {
                    ApiHelper::fail('文件名包含违规内容', ApiCode::ERROR->value);
                }
            }
        }
    }

    private function checkDailyLimit(): void
    {
        if ($this->bypassLimits()) {
            return;
        }
        $limit = (int) ($this->conf['upload_limit'] ?? 0);
        if ($limit <= 0) {
            return;
        }
        $today = date('Y-m-d 00:00:00');
        $count = (int) $this->db->getColumn('SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND addtime>=:today', [':uid' => $this->uid, ':today' => $today]);
        if ($count >= $limit) {
            ApiHelper::fail('今日上传数量已达上限', self::CODE_RATE_LIMIT);
        }
    }

    private function assertUploadedFile(array $file): void
    {
        if (!isset($file['tmp_name'], $file['error']) || (int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            ApiHelper::fail('请选择要上传的文件分块', ApiCode::INVALID_PARAM->value);
        }
    }
}
