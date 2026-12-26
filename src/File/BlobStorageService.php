<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\Storage\StorageInterface;

final class BlobStorageService
{
    private FileRepository $files;

    public function __construct(
        ConnectionInterface $db,
        private StorageInterface $stor
    ) {
        $this->files = new FileRepository($db);
    }

    public function referenceCount(string $hash): int
    {
        return $this->files->countByHash($hash);
    }

    public function deleteIfUnreferenced(string $hash): bool
    {
        if ($hash === '' || $this->referenceCount($hash) > 0) {
            return false;
        }
        if ($this->stor->exists($hash)) {
            return $this->stor->delete($hash);
        }
        return true;
    }
}
