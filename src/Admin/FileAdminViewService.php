<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileRepository;

final class FileAdminViewService
{
    private FileRepository $files;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->files = new FileRepository($db);
    }

    public function findAnyById(int $id): array|false
    {
        return $this->db->getRow('SELECT * FROM pre_file WHERE id = :id LIMIT 1', [':id' => $id]);
    }

    public function viewData(string $hash, string $baseUrl): array|false
    {
        $row = $this->files->findByHash($hash);
        if (!is_array($row)) {
            return false;
        }
        if (empty($row['share_key'])) {
            $shareKey = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
            $this->db->exec(
                'UPDATE pre_file SET share_key=:k WHERE id=:id',
                [':k' => $shareKey, ':id' => intval($row['id'] ?? 0)]
            );
            $row['share_key'] = $shareKey;
        }
        $uploader = null;
        $ownerUid = intval($row['uid'] ?? 0);
        if ($ownerUid > 0) {
            $owner = $this->findUser($ownerUid);
            if (is_array($owner)) {
                $uploader = [
                    'username' => (string) ($owner['username'] ?? ''),
                    'email' => (string) ($owner['email'] ?? ''),
                ];
            }
        }
        $type = (string) ($row['type'] ?? '');
        $storedHash = (string) ($row['hash'] ?? '');
        $shareKey = (string) ($row['share_key'] ?? '');
        return [
            'row' => $row,
            'uploader' => $uploader,
            'icon' => FileFormatter::typeToIcon($type, $this->conf),
            'sizeText' => FileFormatter::sizeFormat(intval($row['size'] ?? 0)),
            'isViewable' => FileFormatter::isView($type, $this->conf),
            'viewType' => FileFormatter::getViewType($type, $this->conf),
            'mime' => FileFormatter::minetype($type),
            'typeDisplay' => strtoupper($type !== '' ? $type : '未知'),
            'directLink' => $baseUrl . 'down.php?hash=' . $storedHash,
            'pageLink' => $baseUrl . 'share.php?key=' . rawurlencode($shareKey),
        ];
    }

    private function findUser(int $uid): array|false
    {
        return $this->db->getRow('SELECT uid,username,nickname,email FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
    }
}
