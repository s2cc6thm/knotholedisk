<?php
if (!defined('IN_CRONLITE')) exit();

class CloudApiUpload
{
    private $db;
    private $uid;
    private $conf;
    private $stor;
    private $drive;
    private $userrow;

    public function __construct($db, int $uid, array $conf, $stor, CloudApiDrive $drive, ?array $userrow = null)
    {
        $this->db = $db;
        $this->uid = $uid;
        $this->conf = $conf;
        $this->stor = $stor;
        $this->drive = $drive;
        $this->userrow = $userrow ?: [];
    }

    private function bypassLimits(): bool
    {
        return intval($this->userrow['level'] ?? 0) > 0;
    }

    private function clientIp(): string
    {
        global $clientip;
        return !empty($clientip) ? (string)$clientip : (function_exists('real_ip') ? real_ip() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
    }

    private function makeTicket(array $payload): string
    {
        $payload['exp'] = time() + 7200;
        return authcode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'ENCODE', SYS_KEY, 7200);
    }

    private function readTicket(string $ticket): array
    {
        if ($ticket === '') cloud_api_fail('ticket 不能为空', -2);
        $raw = authcode($ticket, 'DECODE', SYS_KEY);
        if ($raw === '') cloud_api_fail('ticket 无效或已过期', -2);
        $data = json_decode($raw, true);
        if (!is_array($data) || intval($data['uid'] ?? 0) !== $this->uid || intval($data['exp'] ?? 0) < time()) {
            cloud_api_fail('ticket 无效或已过期', -2);
        }
        if (!preg_match('/^[a-f0-9]{32}$/i', (string)($data['hash'] ?? ''))) cloud_api_fail('ticket 无效或已过期', -2);
        return $data;
    }

    private function storageRemaining(int $addBytes): void
    {
        $res = get_user_resource_info($this->uid);
        if (!is_array($res)) cloud_api_fail('用户不存在', -6);
        $total = intval($res['storage_total'] ?? 0);
        $used = intval($res['storage_used'] ?? 0);
        if ($total > 0 && $used + $addBytes > $total) cloud_api_fail('存储空间不足', -8);
    }

    private function validateName(string $name): string
    {
        $name = trim($name);
        if ($name === '') cloud_api_fail('文件名不能为空', -2);
        if (preg_match('/[\\\\\/:*?"<>|]/', $name) || preg_match('/[\x00-\x1F]/', $name)) cloud_api_fail('文件名包含非法字符', -2);
        if (mb_strlen($name, 'UTF-8') > 200) cloud_api_fail('文件名过长', -2);
        return $name;
    }

    private function checkFilePolicy(string $name, string $ext): void
    {
        if ($this->bypassLimits()) return;
        if (!empty($this->conf['type_block'])) {
            $blocked = explode('|', (string)$this->conf['type_block']);
            if (in_array($ext, $blocked, true)) cloud_api_fail('不支持上传该格式文件', -1);
        }
        if (!empty($this->conf['name_block'])) {
            foreach (explode('|', (string)$this->conf['name_block']) as $word) {
                if ($word !== '' && strpos($name, $word) !== false) cloud_api_fail('文件名包含违规内容', -1);
            }
        }
    }

    private function checkDailyLimit(): void
    {
        if ($this->bypassLimits()) return;
        $limit = intval($this->conf['upload_limit'] ?? 0);
        if ($limit <= 0) return;
        $today = date('Y-m-d 00:00:00');
        $count = intval($this->db->getColumn("SELECT COUNT(*) FROM pre_file WHERE uid=:uid AND addtime>=:today", [':uid' => $this->uid, ':today' => $today]));
        if ($count >= $limit) cloud_api_fail('今日上传数量已达上限', -7);
    }

    public function prepare(array $params): array
    {
        $rawName = cloud_api_text($params, 'name', '');
        $name = $this->validateName($rawName);
        $hash = strtolower(cloud_api_text($params, 'hash', ''));
        if (!preg_match('/^[a-f0-9]{32}$/', $hash)) cloud_api_fail('hash 必须是 32 位 MD5 值', -2);
        if (!isset($params['size'])) cloud_api_fail('size 不能为空', -2);
        $size = intval($params['size']);
        if ($size < 0) cloud_api_fail('size 无效', -2);
        $folderId = max(0, cloud_api_int($params, 'folder_id', 0));
        if ($folderId > 0) $this->drive->assertFolder($folderId);
        $hide = cloud_api_int($params, 'hide', 0) ? 1 : 0;
        $password = isset($params['password']) && !is_array($params['password']) && !is_object($params['password']) ? trim((string)$params['password']) : '';
        if ($password !== '') {
            if (!preg_match('/^[a-zA-Z0-9]{4,64}$/', $password)) cloud_api_fail('文件密码仅支持 4-64 位字母和数字', -2);
        }
        $ext = strtolower(get_file_ext($name));
        $this->checkFilePolicy($name, $ext);
        $limitMb = intval($this->conf['upload_size'] ?? 0);
        if ($limitMb > 0 && $size > $limitMb * 1048576) cloud_api_fail('上传文件大小限制为 ' . $limitMb . 'MB', -1);
        $this->checkDailyLimit();

        $existing = $this->db->getRow("SELECT * FROM pre_file WHERE hash=:hash ORDER BY id ASC LIMIT 1", [':hash' => $hash]);
        if ($existing) {
            $existingSize = intval($existing['size']);
            $existingType = (string)$existing['type'];
            $this->checkFilePolicy($name . '.' . $existingType, strtolower($existingType));
            $limitMbExisting = intval($this->conf['upload_size'] ?? 0);
            if ($limitMbExisting > 0 && $existingSize > $limitMbExisting * 1048576) cloud_api_fail('上传文件大小限制为 ' . $limitMbExisting . 'MB', -1);
            $this->storageRemaining($existingSize);
            $uniqueName = $this->drive->uniqueFileName($folderId, $name);
            $id = $this->drive->insertActiveFile($folderId, $uniqueName, $existingType, $existingSize, $hash, $hide, $password === '' ? null : $password, true);
            $this->drive->applyContentReview($id, $hash, $existingType, $this->bypassLimits());
            $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id LIMIT 1", [':id' => $id]);
            return ['mode' => 'instant', 'completed' => true, 'file' => $this->drive->formatFile($row ?: [])];
        }

        $this->storageRemaining($size);
        $chunks = max(1, intval(ceil($size / (8 * 1024 * 1024))));
        if ($size === 0) $chunks = 1;
        $payload = [
            'uid' => $this->uid,
            'hash' => $hash,
            'name' => $name,
            'size' => $size,
            'ext' => $ext,
            'hide' => $hide,
            'pwd' => $password === '' ? null : $password,
            'folder_id' => $folderId,
            'chunks' => $chunks,
        ];
        if (\lib\StorHelper::is_cloud() && intval($this->conf['uploadfile_type'] ?? 0) === 1) {
            $maxSize = $limitMb > 0 ? $limitMb * 1048576 : 0;
            $param = $this->stor->getUploadParam($hash, $name, $maxSize);
            if (!$param) cloud_api_fail('获取上传参数失败', -9);
            $payload['mode'] = 'third';
            $ticket = $this->makeTicket($payload);
            return [
                'mode' => 'third',
                'completed' => false,
                'ticket' => $ticket,
                'upload' => $param,
                'expires_in' => 7200,
            ];
        }
        $payload['mode'] = 'multipart';
        $ticket = $this->makeTicket($payload);
        return [
            'mode' => 'multipart',
            'completed' => false,
            'ticket' => $ticket,
            'chunk_size' => 8 * 1024 * 1024,
            'chunks' => $chunks,
            'expires_in' => 7200,
        ];
    }

    private function chunkPath(string $ticket, int $chunk): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'api_upload_' . md5($ticket) . '_' . $chunk . '.part';
    }

    private function assertUploadedFile(array $file): void
    {
        if (!isset($file['tmp_name']) || !isset($file['error']) || intval($file['error']) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            cloud_api_fail('请选择要上传的文件分块', -2);
        }
    }

    public function part(array $params, array $files): array
    {
        $ticket = cloud_api_text($params, 'ticket', '');
        $data = $this->readTicket($ticket);
        if (($data['mode'] ?? '') !== 'multipart') cloud_api_fail('当前上传任务不是分块模式', -2);
        if (!isset($files['file'])) cloud_api_fail('请选择要上传的文件分块', -2);
        $this->assertUploadedFile($files['file']);
        $chunk = cloud_api_int($params, 'chunk', 0);
        $chunks = intval($data['chunks'] ?? 1);
        if ($chunk < 1 || $chunk > $chunks) cloud_api_fail('chunk 超出范围', -2);
        $hash = (string)$data['hash'];
        $size = intval($data['size']);
        $ext = (string)$data['ext'];
        $tmp = $files['file']['tmp_name'];
        if ($chunks > 1) {
            $target = $this->chunkPath($ticket, $chunk);
            if (!move_uploaded_file($tmp, $target)) cloud_api_fail('分块保存失败', -9);
            if ($chunk < $chunks) return ['chunk' => $chunk, 'completed' => false];
            $merged = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'api_merge_' . md5($ticket) . '.tmp';
            $out = @fopen($merged, 'wb');
            if (!$out) cloud_api_fail('文件合并失败', -9);
            for ($i = 1; $i <= $chunks; $i++) {
                $part = $this->chunkPath($ticket, $i);
                $in = @fopen($part, 'rb');
                if (!$in) {
                    fclose($out);
                    @unlink($merged);
                    cloud_api_fail('缺少第 ' . $i . ' 个分块', -1);
                }
                while (!feof($in)) fwrite($out, fread($in, 1024 * 200));
                fclose($in);
                @unlink($part);
            }
            fclose($out);
            if (filesize($merged) !== $size) {
                @unlink($merged);
                cloud_api_fail('文件大小校验失败', -1);
            }
            if (!hash_equals($hash, md5_file($merged))) {
                @unlink($merged);
                cloud_api_fail('文件 MD5 校验失败', -1);
            }
            $saved = $this->stor->savefile($hash, $merged, minetype($ext));
            if (!$saved) {
                @unlink($merged);
                cloud_api_fail('文件保存失败', -9);
            }
            return ['chunk' => $chunk, 'completed' => true];
        }
        if (filesize($tmp) !== $size) cloud_api_fail('文件大小校验失败', -1);
        if (!hash_equals($hash, md5_file($tmp))) cloud_api_fail('文件 MD5 校验失败', -1);
        $saved = $this->stor->upload($hash, $tmp, minetype($ext));
        if (!$saved) cloud_api_fail('文件上传失败', -9);
        return ['chunk' => $chunk, 'completed' => true];
    }

    public function complete(array $params): array
    {
        $ticket = cloud_api_text($params, 'ticket', '');
        $data = $this->readTicket($ticket);
        $hash = (string)$data['hash'];
        if (!$this->stor->exists($hash)) cloud_api_fail('文件尚未上传完成', -1);
        $size = intval($data['size']);
        $info = $this->stor->getinfo($hash);
        if (is_array($info) && isset($info['length']) && intval($info['length']) !== $size) cloud_api_fail('文件大小校验失败', -1);
        $folderId = intval($data['folder_id'] ?? 0);
        if ($folderId > 0) $this->drive->assertFolder($folderId);
        $this->storageRemaining($size);
        $name = (string)$data['name'];
        $ext = (string)$data['ext'];
        $uniqueName = $this->drive->uniqueFileName($folderId, $name);
        $id = $this->drive->insertActiveFile($folderId, $uniqueName, $ext, $size, $hash, intval($data['hide'] ?? 0), !empty($data['pwd']) ? (string)$data['pwd'] : null, true);
        $this->drive->applyContentReview($id, $hash, $ext, $this->bypassLimits());
        $row = $this->db->getRow("SELECT * FROM pre_file WHERE id=:id LIMIT 1", [':id' => $id]);
        return ['file' => $this->drive->formatFile($row ?: [])];
    }
}
