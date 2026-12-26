<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileShareService;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\Support\Http;
use KnotholeDisk\User\QuotaAlertService;
use KnotholeDisk\User\QuotaService;

final class DriveContext
{
    public readonly FileRepository $files;
    public readonly FileWriteRepository $writes;
    public readonly FolderRepository $folders;
    public readonly FilePasswordService $passwords;
    public readonly FileShareService $share;
    public readonly FileLifecycleService $lifecycle;
    public readonly QuotaService $quota;
    public readonly QuotaAlertService $alerts;
    public readonly DriveAccess $access;
    public readonly DriveFormatter $formatter;
    public readonly DriveStorage $storage;
    public readonly DriveFileWriter $fileWriter;

    private string $base;
    private string $clientIp;

    public function __construct(
        private ConnectionInterface $db,
        StorageInterface $stor,
        private int $uid,
        private array $conf,
        private ?array $userrow,
        ?string $clientIp,
        string $baseUrl,
        public readonly SessionStoreInterface $session
    ) {
        $this->base = $baseUrl;
        $this->clientIp = $clientIp ?? Http::realIp();
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->folders = new FolderRepository($db);
        $this->passwords = new FilePasswordService($db);
        $this->share = new FileShareService($this->folders, $this->writes);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $this->clientIp);
        $this->quota = new QuotaService($db, $conf);
        $this->alerts = new QuotaAlertService($db, $conf);
        $this->access = new DriveAccess($this->files, $this->folders, $this->uid);
        $this->formatter = new DriveFormatter($this->share, $this->conf, $this->base);
        $this->storage = new DriveStorage($this->quota, $this->uid);
        $this->fileWriter = new DriveFileWriter($this->writes, $this->quota, $this->alerts, $this->conf, $this->base, $this->uid, $this->clientIp);
    }

    public function db(): ConnectionInterface
    {
        return $this->db;
    }

    public function uid(): int
    {
        return $this->uid;
    }

    public function userrow(): ?array
    {
        return $this->userrow;
    }

    public function base(): string
    {
        return $this->base;
    }

    public function clientIp(): string
    {
        return $this->clientIp;
    }

    public function logAction(string $action, string $details): void
    {
        $this->writes->logAction($this->uid, $action, $details, $this->clientIp);
    }
}
