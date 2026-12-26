<?php

declare(strict_types=1);

namespace KnotholeDisk\Admin;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;

final class FileAdminViewService
{
    private FileRepository $files;

    public function __construct(
        private ConnectionInterface $db,
        private array $conf = []
    ) {
        $this->files = new FileRepository($db);
    }

    public function findAnyById(int $id): ?FileRecord
    {
        $row = $this->db->getRow('SELECT * FROM kd_file WHERE id = :id LIMIT 1', [':id' => $id]);
        return is_array($row) ? FileRecord::fromRow($row) : null;
    }

    public function viewData(string $hash, string $baseUrl): ?array
    {
        $row = $this->files->findByHash($hash);
        if ($row === null) {
            return null;
        }
        $shareKey = $row->shareKey;
        if ($shareKey === null) {
            $shareKey = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
            $this->db->exec(
                'UPDATE kd_file SET share_key=:k WHERE id=:id',
                [':k' => $shareKey, ':id' => $row->id]
            );
            $row = FileRecord::fromRow(array_merge($row->toRow(), ['share_key' => $shareKey]));
        }
        $uploader = null;
        if ($row->uid > 0) {
            $owner = $this->findUser($row->uid);
            if (is_array($owner)) {
                $uploader = [
                    'username' => (string) ($owner['username'] ?? ''),
                    'email' => (string) ($owner['email'] ?? ''),
                ];
            }
        }
        return [
            'row' => $row->toRow(),
            'uploader' => $uploader,
            'icon' => FileFormatter::typeToIcon($row->type, $this->conf),
            'sizeText' => FileFormatter::sizeFormat($row->size),
            'isViewable' => FileFormatter::isView($row->type, $this->conf),
            'viewType' => FileFormatter::getViewType($row->type, $this->conf),
            'mime' => FileFormatter::minetype($row->type),
            'typeDisplay' => strtoupper($row->type !== '' ? $row->type : '未知'),
            'directLink' => $baseUrl . 'down.php?hash=' . $row->hash,
            'pageLink' => $baseUrl . 'share.php?key=' . rawurlencode($shareKey),
        ];
    }

    private function findUser(int $uid): array|false
    {
        return $this->db->getRow('SELECT uid,username,nickname,email FROM kd_user WHERE uid=:uid LIMIT 1', [':uid' => $uid]);
    }
}
