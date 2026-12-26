<?php

declare(strict_types=1);

namespace KnotholeDisk\Api;

use KnotholeDisk\Core\SessionStoreInterface;
use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\GuestDriveService;
use KnotholeDisk\Storage\StorageInterface;

final class DriveActionDispatcher
{
    public function __construct(
        private ConnectionInterface $db,
        private StorageInterface $stor,
        private array $conf,
        private string $clientIp,
        private bool $isUser,
        private int $uid,
        private ?array $userRow,
        private SessionStoreInterface $session,
        private string $siteUrl
    ) {
    }

    public function dispatch(string $action, ApiInput $input): array
    {
        if (!$this->isUser) {
            $guest = new GuestDriveService($this->db, $this->stor, $this->conf, $this->clientIp, $this->session, $this->siteUrl, (string) ($this->conf['syskey'] ?? ''));
            return (new DriveGuestActionService($guest))->dispatch($action, $input);
        }
        $ctx = new DriveContext($this->db, $this->stor, $this->uid, $this->conf, $this->userRow, $this->clientIp, $this->siteUrl, $this->session);
        return (new DriveUserActionService(new DriveServiceFactory($ctx)))->dispatch($action, $input);
    }
}
