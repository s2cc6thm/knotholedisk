<?php

declare(strict_types=1);

namespace RainbowDrive\Storage\Driver;

use RainbowDrive\Storage\StorageInterface;

class SaeStorage implements StorageInterface
{
    private mixed $storage = null;
    private ?string $errmsg = null;
    private string $domain;
    private string $path = 'file/';

    public function __construct(string $domain)
    {
        $this->storage = new \SaeStorage();
        $this->domain = $domain;
    }

    public function getClient(): mixed
    {
        return $this->storage;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        $exists = (bool) $this->storage->fileExists($this->domain, $this->path . $name);
        if (!$exists) {
            $this->errmsg = 'file not exists';
        }
        return $exists;
    }

    public function get(string $name): string|false
    {
        $content = $this->storage->read($this->domain, $this->path . $name);
        if ($content === false) {
            $this->errmsg = 'read failed';
            return false;
        }
        return (string) $content;
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        echo $this->storage->read($this->domain, $this->path . $name);
        return true;
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        $ok = (bool) $this->storage->upload($this->domain, $this->path . $name, $tmpfile);
        if (!$ok) {
            $this->errmsg = 'upload failed';
        }
        return $ok;
    }

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        return $this->upload($name, $tmpfile, $contentType);
    }

    public function getinfo(string $name): array|false
    {
        $res = $this->storage->getAttr($this->domain, $this->path . $name);
        if (!is_array($res)) {
            return false;
        }
        return [
            'length' => $res['length'] ?? 0,
            'content_type' => $res['content_type'] ?? null,
        ];
    }

    public function delete(string $name): bool
    {
        return (bool) $this->storage->delete($this->domain, $this->path . $name);
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        return false;
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        return false;
    }
}
