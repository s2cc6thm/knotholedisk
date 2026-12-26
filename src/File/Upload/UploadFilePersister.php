<?php

declare(strict_types=1);

namespace KnotholeDisk\File\Upload;

use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\GuestSession;
use KnotholeDisk\File\UploadPolicy;
use KnotholeDisk\File\UploadSession;
use KnotholeDisk\File\UploadSessionStore;
use KnotholeDisk\User\QuotaAlertService;
use KnotholeDisk\User\QuotaResource;
use KnotholeDisk\User\QuotaService;

final class UploadFilePersister
{
    public function __construct(
        private ConnectionInterface $db,
        private UploadSessionStore $sessions,
        private FileRepository $files,
        private FileWriteRepository $writes,
        private QuotaService $quota,
        private QuotaAlertService $alerts,
        private UploadPolicy $policy,
        private SessionStoreInterface $session,
        private int $uid,
        private string $clientIp,
        private string $systemKey
    ) {
    }

    public function assertUserStorageQuota(int $size): void
    {
        if ($this->uid <= 0) {
            return;
        }
        $user = $this->db->getRow('SELECT * FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $this->uid]);
        if (!is_array($user)) {
            return;
        }
        $quota = $this->quota->evaluateQuota($user, false, QuotaResource::STORAGE, $size);
        if (!$quota->isAllowed()) {
            throw new BusinessException($quota->message . '，请联系管理员');
        }
    }

    public function createInstantUploadRecord(UploadSession $draft, string $uniqueName, FileRecord $existing): array
    {
        $id = $this->writes->insert([
            'name' => $uniqueName,
            'type' => $existing->type,
            'size' => $existing->size,
            'hash' => $draft->hash,
            'ip' => $this->clientIp,
            'hide' => $draft->hide,
            'pwd' => $draft->pwd,
            'uid' => $this->uid,
            'folder_id' => $draft->folderId,
        ]);
        if ($id === false) {
            Logger::error('Instant upload record insert failed: ' . (string) $this->db->error());
            throw new BusinessException('文件记录保存失败，请稍后重试');
        }
        $this->recordOwnershipAndQuota($id, $existing->size);
        return [
            'code' => 1,
            'msg' => '文件上传成功！(秒传)',
            'exists' => 0,
            'hash' => $draft->hash,
            'name' => $uniqueName,
            'size' => $existing->size,
            'type' => $existing->type,
            'id' => $id,
        ];
    }

    public function finalizeUpload(UploadSession $uploadSession): array
    {
        UploadPayloadValidator::assertValidHash($uploadSession->hash);
        $this->policy->assertFolderWritable($uploadSession->folderId);
        $name = $this->files->uniqueFileName($this->uid, $uploadSession->folderId, $uploadSession->name);
        $id = $this->writes->insert([
            'name' => $name,
            'type' => $uploadSession->ext,
            'size' => $uploadSession->size,
            'hash' => $uploadSession->hash,
            'ip' => $this->clientIp,
            'hide' => $uploadSession->hide,
            'pwd' => $uploadSession->pwd,
            'uid' => $this->uid,
            'folder_id' => $uploadSession->folderId,
        ]);
        if ($id === false) {
            Logger::error('Upload record insert failed: ' . (string) $this->db->error());
            throw new BusinessException('文件记录保存失败，请稍后重试');
        }
        $this->recordOwnershipAndQuota($id, $uploadSession->size);
        $this->policy->applyContentSafety($id, $uploadSession->hash, $uploadSession->ext);
        $this->sessions->clear($uploadSession->uploadId !== '' ? $uploadSession->uploadId : $uploadSession->hash);

        return [
            'code' => 1,
            'msg' => '文件上传成功！',
            'exists' => 0,
            'hash' => $uploadSession->hash,
            'name' => $name,
            'size' => $uploadSession->size,
            'type' => $uploadSession->ext,
            'id' => $id,
        ];
    }

    private function recordOwnershipAndQuota(int $fileId, int $sizeBytes): void
    {
        if ($this->uid > 0) {
            $this->quota->adjustStorageUsed($this->uid, $sizeBytes);
            $this->alerts->checkAndSendQuotaAlert($this->uid, QuotaResource::STORAGE);
            return;
        }
        $fileIds = $this->session->get('fileids', []);
        if (!is_array($fileIds)) {
            $fileIds = [];
        }
        $fileIds[] = $fileId;
        $this->session->set('fileids', $fileIds);
        GuestSession::addGuestFileId($fileId, $this->session, $this->systemKey);
    }
}
