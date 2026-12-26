<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use Throwable;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\Upload\UploadChunkService;
use KnotholeDisk\File\Upload\UploadFilePersister;
use KnotholeDisk\File\Upload\UploadPayloadValidator;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\User\QuotaAlertService;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\Upload\UploadCompleteInput;
use KnotholeDisk\User\Upload\UploadPartInput;
use KnotholeDisk\User\Upload\UploadPrecheckInput;
use KnotholeDisk\User\Upload\UploadRequestInput;
use KnotholeDisk\User\UserRecord;

final class UploadService
{

    private array $conf;
    private UploadSessionStore $sessions;
    private FileRepository $files;
    private UploadPayloadValidator $validator;
    private UploadChunkService $chunks;
    private UploadFilePersister $persister;
    private int $uid;
    private bool $isLoggedIn;

    public function __construct(
        ConnectionInterface $db,
        StorageInterface $stor,
        array $conf,
        int $uid,
        string $clientIp,
        bool $isLoggedIn,
        ?UserRecord $user,
        SessionStoreInterface $session,
        string $siteUrl
    ) {
        $this->uid = $uid;
        $this->isLoggedIn = $isLoggedIn;
        $this->conf = UploadPolicy::resolveEffectiveConfig($conf, $isLoggedIn, $user);
        $store = $session;
        $this->sessions = new UploadSessionStore($uid, $store);
        $this->files = new FileRepository($db);
        $writes = new FileWriteRepository($db);
        $policy = new UploadPolicy(
            $this->conf,
            $uid,
            $clientIp,
            $isLoggedIn,
            $this->files,
            new FolderRepository($db),
            $writes,
            $siteUrl
        );
        $this->validator = new UploadPayloadValidator($policy, $this->conf);
        $this->chunks = new UploadChunkService($this->sessions, $stor, $this->conf);
        $this->persister = new UploadFilePersister(
            $db,
            $this->sessions,
            $this->files,
            $writes,
            new QuotaService($db, $this->conf),
            new QuotaAlertService($db, $this->conf),
            $policy,
            $store,
            $uid,
            $clientIp,
            (string) ($conf['syskey'] ?? '')
        );
    }

    public function handleRequest(UploadRequestInput $request): array
    {
        try {
            if ((int) ($this->conf['forcelogin'] ?? 0) === 1 && !$this->isLoggedIn) {
                throw new BusinessException('请先登录后上传');
            }
            if ($request->act === null || $request->act === '') {
                return ['code' => ApiCode::NO_ACTION->value, 'msg' => 'No Act'];
            }
            return match ($request->act) {
                'pre_upload' => $this->preUpload($request->precheck),
                'upload_part' => $this->uploadPart($request->part),
                'complete_upload' => $this->completeUpload($request->complete),
                default => ['code' => ApiCode::NO_ACTION->value, 'msg' => 'No Act'],
            };
        } catch (BusinessException $e) {
            return ['code' => (int) $e->getCode() ?: ApiCode::ERROR->value, 'msg' => $e->getMessage()];
        } catch (Throwable $e) {
            Logger::error('Upload failed: ' . $e->getMessage());
            return ['code' => ApiCode::ERROR->value, 'msg' => '上传处理失败，请稍后重试'];
        }
    }

    public function preUpload(UploadPrecheckInput $input): array
    {
        $draft = $this->validator->validatePrecheck($input);
        $this->persister->assertUserStorageQuota($draft->size);

        $existing = $this->files->findByHash($draft->hash);
        $uniqueName = $this->files->uniqueFileName($this->uid, $draft->folderId, $draft->name);
        if ($existing !== null) {
            return $this->persister->createInstantUploadRecord($draft, $uniqueName, $existing);
        }

        return $this->chunks->initiateTransfer($draft, $uniqueName);
    }

    public function uploadPart(UploadPartInput $input): array
    {
        return $this->chunks->uploadPart($input);
    }

    public function completeUpload(UploadCompleteInput $input): array
    {
        $hash = trim($input->hash);
        $key = trim($input->uploadId) !== '' ? trim($input->uploadId) : $hash;
        $uploadSession = $this->sessions->load($key);
        if ($uploadSession === null
            || ($hash !== '' && strtolower($hash) !== strtolower($uploadSession->hash))
        ) {
            throw new BusinessException('参数校验失败，请刷新页面重试');
        }
        return $this->persister->finalizeUpload($uploadSession);
    }
}
