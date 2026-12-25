<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\Storage\StorageInterface;

final class ApiServiceFactory
{
    private ?DriveContext $ctx = null;
    private ?DriveServiceFactory $drive = null;
    private ?SystemInfoService $system = null;
    private ?AccountProfileService $account = null;
    private ?CloudApiUpload $upload = null;
    private ?CloudApiQuota $quota = null;
    private ?CloudApiShop $shop = null;
    private ?CloudApiFileOrder $fileOrder = null;
    private ?CloudApiWallet $wallet = null;
    private ?CloudApiMessages $messages = null;

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed>|null $authUser
     * @param array<string, mixed> $manifest
     */
    public function __construct(
        private ConnectionInterface $db,
        private StorageInterface $stor,
        private array $conf,
        private string $clientIp,
        private int $authUid,
        private ?array $authUser,
        private array $manifest,
        private ApiAuthService $apiAuth
    ) {
    }

    public function resolve(string $service): object
    {
        return match ($service) {
            'auth' => $this->apiAuth,
            'system' => $this->system(),
            'account' => $this->account(),
            'files' => $this->drive()->files(),
            'folders' => $this->drive()->folders(),
            'recycle' => $this->drive()->recycle(),
            'transfer' => $this->drive()->transfer(),
            'upload' => $this->upload(),
            'quota' => $this->quota(),
            'shop' => $this->shop(),
            'fileOrder' => $this->fileOrder(),
            'wallet' => $this->wallet(),
            'messages' => $this->messages(),
            default => ApiHelper::fail('未知的路由服务', ApiCode::INTERNAL_ERROR->value),
        };
    }

    public function context(): DriveContext
    {
        return $this->ctx ??= new DriveContext($this->db, $this->stor, $this->authUid, $this->conf, $this->authUser, $this->clientIp);
    }

    public function drive(): DriveServiceFactory
    {
        return $this->drive ??= new DriveServiceFactory($this->context());
    }

    public function system(): SystemInfoService
    {
        return $this->system ??= new SystemInfoService($this->db, $this->conf, $this->manifest);
    }

    public function account(): AccountProfileService
    {
        return $this->account ??= new AccountProfileService($this->apiAuth, $this->authUid, $this->authUser);
    }

    public function upload(): CloudApiUpload
    {
        return $this->upload ??= new CloudApiUpload($this->db, $this->authUid, $this->conf, $this->stor, $this->context(), $this->authUser);
    }

    public function quota(): CloudApiQuota
    {
        return $this->quota ??= new CloudApiQuota($this->db, $this->authUid, $this->conf);
    }

    public function shop(): CloudApiShop
    {
        return $this->shop ??= new CloudApiShop($this->db, $this->authUid, $this->conf, $this->context(), $this->authUser);
    }

    public function fileOrder(): CloudApiFileOrder
    {
        return $this->fileOrder ??= new CloudApiFileOrder($this->db, $this->authUid, $this->conf, $this->context(), $this->authUser);
    }

    public function wallet(): CloudApiWallet
    {
        return $this->wallet ??= new CloudApiWallet($this->db, $this->authUid, $this->conf, $this->authUser);
    }

    public function messages(): CloudApiMessages
    {
        return $this->messages ??= new CloudApiMessages($this->db, $this->authUid, $this->conf);
    }
}
