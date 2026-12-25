<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\SessionStoreInterface;
use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\GuestDriveService;
use RainbowDrive\Storage\StorageInterface;

final class DriveActionDispatcher
{
    private const FIELD_ALIASES = [
        'target_folder_id' => ['target_folder_id', 'target_id', 'target_folder'],
        'expiry' => ['expiry', 'share_expiry'],
    ];

    /**
     * @param array<string, mixed> $conf
     * @param array<string, mixed>|null $userRow
     */
    public function __construct(
        private ConnectionInterface $db,
        private StorageInterface $stor,
        private array $conf,
        private string $clientIp,
        private bool $isUser,
        private int $uid,
        private ?array $userRow = null,
        private ?SessionStoreInterface $session = null
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function dispatch(string $action, ApiInput $input): array
    {
        $normalized = self::normalizeAliases($input);
        if (!$this->isUser) {
            $guest = new GuestDriveService($this->db, $this->stor, $this->conf, $this->clientIp, $this->session);
            return (new DriveGuestActionService($guest))->dispatch($action, $normalized);
        }
        $ctx = new DriveContext($this->db, $this->stor, $this->uid, $this->conf, $this->userRow, $this->clientIp);
        return (new DriveUserActionService(new DriveServiceFactory($ctx)))->dispatch($action, $normalized);
    }

    public static function normalizeAliases(ApiInput $input): ApiInput
    {
        $values = $input->all();
        foreach (self::FIELD_ALIASES as $canonical => $aliases) {
            if (array_key_exists($canonical, $values)) {
                continue;
            }
            foreach ($aliases as $alias) {
                if (array_key_exists($alias, $values)) {
                    $values[$canonical] = $values[$alias];
                    break;
                }
            }
        }
        return ApiInput::fromArray($values);
    }
}
