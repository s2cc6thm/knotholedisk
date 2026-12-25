<?php

declare(strict_types=1);

/*
 * Web 端文件上传服务：协调预上传（秒传/直传/分片初始化）、分片写入与上传完成落库。
 * 校验、传输与落库细节分别由 Upload 命名空间下的协作者承担。
 */

namespace RainbowDrive\File;

use Throwable;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\BusinessException;
use RainbowDrive\Core\Logger;
use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\Upload\UploadChunkService;
use RainbowDrive\File\Upload\UploadFilePersister;
use RainbowDrive\File\Upload\UploadPayloadValidator;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\Support\Security;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaService;
use RainbowDrive\User\Upload\UploadCompleteInput;
use RainbowDrive\User\Upload\UploadPartInput;
use RainbowDrive\User\Upload\UploadPrecheckInput;
use RainbowDrive\User\Upload\UploadRequestInput;
use RainbowDrive\User\UserRecord;

final class UploadService
{
    /** @var array<string, mixed> */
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
        ?UserRecord $user = null,
        ?SessionStoreInterface $session = null
    ) {
        $this->uid = $uid;
        $this->isLoggedIn = $isLoggedIn;
        $this->conf = UploadPolicy::resolveEffectiveConfig($conf, $isLoggedIn, $user);
        $store = $session ?? App::session();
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
            $writes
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
            $clientIp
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
            if (!Security::csrfVerify($request->csrfToken)) {
                throw new BusinessException('CSRF TOKEN ERROR', ApiCode::ERROR->value);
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
        $uploadSession = $this->sessions->load($hash);
        if ($uploadSession === null) {
            throw new BusinessException('参数校验失败，请刷新页面重试');
        }
        return $this->persister->finalizeUpload($uploadSession);
    }
}
