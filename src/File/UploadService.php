<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use Exception;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\Support\Security;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

final class UploadService
{
    private array $conf;
    private UploadSessionStore $sessions;
    private FileRepository $files;
    private FileWriteRepository $writes;
    private QuotaService $quota;
    private QuotaAlertService $alerts;
    private UploadPolicy $policy;

    public function __construct(
        private ConnectionInterface $db,
        private StorageInterface $stor,
        array $conf,
        private int $uid,
        private string $clientIp,
        private bool $isLoggedIn,
        ?array $userRow = null
    ) {
        $this->conf = $conf;
        if ($this->isLoggedIn && is_array($userRow) && (int) ($userRow['level'] ?? 0) > 0) {
            $this->conf['upload_limit'] = 0;
            $this->conf['videoreview'] = 0;
            $this->conf['type_block'] = null;
            $this->conf['name_block'] = null;
        }
        $this->sessions = new UploadSessionStore($this->uid);
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->quota = new QuotaService($db, $this->conf);
        $this->alerts = new QuotaAlertService($db, $this->conf);
        $this->policy = new UploadPolicy(
            $this->conf,
            $this->uid,
            $this->clientIp,
            $this->isLoggedIn,
            $this->files,
            new FolderRepository($db),
            $this->writes
        );
    }

    public function handleRequest(?string $act, array $post, array $files): array
    {
        try {
            if ((int) ($this->conf['forcelogin'] ?? 0) === 1 && !$this->isLoggedIn) {
                throw new Exception('请先登录后上传');
            }
            if ($act === null || $act === '') {
                return ['code' => ApiCode::NO_ACTION->value, 'msg' => 'No Act'];
            }
            if (!Security::csrfVerify()) {
                throw new Exception('CSRF TOKEN ERROR', ApiCode::ERROR->value);
            }
            return match ($act) {
                'pre_upload' => $this->preUpload($post),
                'upload_part' => $this->uploadPart($post, $files),
                'complete_upload' => $this->completeUpload($post),
                default => ['code' => ApiCode::NO_ACTION->value, 'msg' => 'No Act'],
            };
        } catch (Exception $e) {
            return ['code' => (int) $e->getCode() ?: ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        }
    }

    public function preUpload(array $post): array
    {
        $name = trim(htmlspecialchars((string) ($post['name'] ?? '')));
        $hash = trim((string) ($post['hash'] ?? ''));
        $size = (int) ($post['size'] ?? 0);
        $show = isset($post['show']) ? (int) $post['show'] : 1;
        $hide = $show === 1 ? 0 : 1;
        $ispwd = (int) ($post['ispwd'] ?? 0);
        $rawPwd = $ispwd === 1 ? trim(htmlspecialchars((string) ($post['pwd'] ?? ''))) : '';
        $folderId = max(0, isset($post['folder_id']) ? (int) $post['folder_id'] : 0);
        $this->policy->assertFolderWritable($folderId);
        if ($name === '') {
            throw new Exception('文件名不能为空');
        }
        if (preg_match('/^[0-9a-z]{32}$/i', $hash) !== 1) {
            throw new Exception('Hash格式错误');
        }
        if ($rawPwd !== '' && preg_match('/^[a-zA-Z0-9]+$/', $rawPwd) !== 1) {
            throw new Exception('文件密码只能为字母和数字');
        }
        $pwd = $rawPwd !== '' ? FilePasswordService::hashForStorage($rawPwd) : null;
        $ext = FileDelivery::getFileExt($name);
        $this->policy->assertFileAllowed($name, $ext);
        $limitSize = (int) ($this->conf['upload_size'] ?? 0);
        if ($limitSize > 0 && $size > $limitSize * FileLimits::MEGABYTE_BYTES) {
            throw new Exception("上传文件大小限制{$limitSize}MB");
        }
        $this->policy->assertDailyLimit();
        if ($this->uid > 0) {
            $user = $this->db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $this->uid]);
            if (is_array($user)) {
                $quota = $this->quota->checkQuota($user, false, QuotaResource::STORAGE, $size);
                if ($quota['code'] !== 0) {
                    throw new Exception($quota['msg'] . '，请联系管理员');
                }
            }
        }
        $row = $this->files->findByHash($hash);
        $name = $this->files->uniqueFileName($this->uid, $folderId, $name);
        if (is_array($row)) {
            $id = $this->writes->insert([
                'name' => $name,
                'type' => $row['type'],
                'size' => $row['size'],
                'hash' => $hash,
                'ip' => $this->clientIp,
                'hide' => $hide,
                'pwd' => $pwd,
                'uid' => $this->uid,
                'folder_id' => $folderId,
            ]);
            if ($id === false) {
                throw new Exception('数据库写入失败: ' . $this->db->error());
            }
            if ($this->uid === 0) {
                $_SESSION['fileids'][] = $id;
                GuestSession::addGuestFileId($id);
            } else {
                $this->quota->adjustStorageUsed($this->uid, intval($row['size']));
                $this->alerts->checkAndSendQuotaAlert($this->uid, QuotaResource::STORAGE);
            }
            return [
                'code' => 1,
                'msg' => '文件上传成功！(秒传)',
                'exists' => 0,
                'hash' => $hash,
                'name' => $name,
                'size' => $row['size'],
                'type' => $row['type'],
                'id' => $id,
            ];
        }
        $uploadData = [
            'name' => $name,
            'hash' => $hash,
            'size' => $size,
            'ext' => $ext,
            'hide' => $hide,
            'pwd' => $pwd,
            'folder_id' => $folderId,
        ];
        if (StorageFactory::isCloud($this->conf) && (int) ($this->conf['uploadfile_type'] ?? 0) === 1) {
            $param = $this->stor->getUploadParam($hash, $name, $limitSize * FileLimits::MEGABYTE_BYTES);
            if (!$param) {
                throw new Exception('获取上传参数失败: ' . $this->stor->errmsg());
            }
            $uploadData['chunks'] = 1;
            $this->sessions->save($hash, $uploadData);
            return [
                'code' => ApiCode::OK->value,
                'third' => true,
                'hash' => $hash,
                'url' => $param['url'],
                'post' => $param['post'],
            ];
        }
        $chunks = (int) ceil($size / FileLimits::UPLOAD_CHUNK_BYTES);
        $uploadData['chunks'] = $chunks;
        $this->sessions->save($hash, $uploadData);
        return [
            'code' => ApiCode::OK->value,
            'third' => false,
            'hash' => $hash,
            'chunksize' => FileLimits::UPLOAD_CHUNK_BYTES,
            'chunks' => $chunks,
        ];
    }

    public function uploadPart(array $post, array $files): array
    {
        if (!isset($files['file'])) {
            throw new Exception('请选择文件');
        }
        $chunk = (int) ($post['chunk'] ?? 0);
        $hash = trim((string) ($post['hash'] ?? ''));
        $sessionData = $this->sessions->load($hash);
        if (!$sessionData) {
            throw new Exception('参数校验失败，请刷新页面重试');
        }
        if (preg_match('/^[0-9a-z]{32}$/i', $hash) !== 1) {
            throw new Exception('Hash格式错误');
        }
        $chunks = (int) $sessionData['chunks'];
        $ext = (string) $sessionData['ext'];
        $tempFile = (string) $files['file']['tmp_name'];
        if ($chunks > 1) {
            $partFile = sys_get_temp_dir() . '/' . $hash . '.part' . $chunk;
            if (!move_uploaded_file($tempFile, $partFile)) {
                throw new Exception("文件第{$chunk}分块上传失败");
            }
            if ($chunks === $chunk) {
                $savePathTemp = FileDelivery::filePartMerge($hash, $chunks);
                if (!$this->stor->savefile($hash, $savePathTemp, FileFormatter::minetype($ext))) {
                    throw new Exception('文件保存失败: ' . $this->stor->errmsg());
                }
                return ['code' => ApiCode::OK->value, 'chunk' => $chunk, 'completed' => true];
            }
            return ['code' => ApiCode::OK->value, 'chunk' => $chunk];
        }
        $realHash = md5_file($tempFile);
        $realSize = filesize($tempFile);
        if (!$this->stor->upload($hash, $tempFile, FileFormatter::minetype($ext))) {
            throw new Exception('文件上传失败: ' . $this->stor->errmsg());
        }
        if ($realSize != $sessionData['size']) {
            throw new Exception('文件大小校验失败');
        }
        if ($realHash !== $hash) {
            throw new Exception('文件MD5校验失败');
        }
        return ['code' => ApiCode::OK->value, 'completed' => true];
    }

    public function completeUpload(array $post): array
    {
        $hash = trim((string) ($post['hash'] ?? ''));
        $sessionData = $this->sessions->load($hash);
        if (!$sessionData) {
            throw new Exception('参数校验失败，请刷新页面重试');
        }
        return $this->finalizeUpload($hash, $sessionData);
    }

    private function finalizeUpload(string $hash, array $sessionData): array
    {
        if (preg_match('/^[0-9a-z]{32}$/i', $hash) !== 1) {
            throw new Exception('Hash格式错误');
        }
        $folderId = max(0, isset($sessionData['folder_id']) ? (int) $sessionData['folder_id'] : 0);
        $this->policy->assertFolderWritable($folderId);
        $name = $this->files->uniqueFileName($this->uid, $folderId, (string) $sessionData['name']);
        $id = $this->writes->insert([
            'name' => $name,
            'type' => $sessionData['ext'],
            'size' => $sessionData['size'],
            'hash' => $hash,
            'ip' => $this->clientIp,
            'hide' => isset($sessionData['hide']) ? (int) $sessionData['hide'] : 0,
            'pwd' => $sessionData['pwd'] ?? null,
            'uid' => $this->uid,
            'folder_id' => $folderId,
        ]);
        if ($id === false) {
            throw new Exception('数据库写入失败: ' . $this->db->error());
        }
        if ($this->uid > 0) {
            $this->quota->adjustStorageUsed($this->uid, intval($sessionData['size']));
            $this->alerts->checkAndSendQuotaAlert($this->uid, QuotaResource::STORAGE);
        } else {
            $_SESSION['fileids'][] = $id;
            GuestSession::addGuestFileId($id);
        }
        $this->policy->applyContentSafety($id, $hash, (string) $sessionData['ext']);
        $this->sessions->clear($hash);
        return [
            'code' => 1,
            'msg' => '文件上传成功！',
            'exists' => 0,
            'hash' => $hash,
            'name' => $name,
            'size' => $sessionData['size'],
            'type' => $sessionData['ext'],
            'id' => $id,
        ];
    }
}
