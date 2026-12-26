<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage\Driver;

use KnotholeDisk\Storage\StorageInterface;

class LocalStorage implements StorageInterface
{
    private string $path;
    private array $readPaths = [];
    private ?string $errmsg = null;

    public function __construct(string $filepath = '')
    {
        $root = defined('ROOT') ? (string) ROOT : dirname(__DIR__, 3) . '/';
        $privatePath = $root . 'private_uploads/';
        if (!is_dir($privatePath)) {
            mkdir($privatePath, 0750, true);
        }
        $this->path = ($filepath !== '' && is_dir($filepath)) ? rtrim($filepath, '/\\') . '/' : $privatePath;
        $this->readPaths[] = $privatePath;
        if (realpath($this->path) !== realpath($privatePath)) {
            $this->readPaths[] = $this->path;
        }
    }

    public function getClient(): mixed
    {
        return null;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        return $this->readPath($name) !== false;
    }

    private function isSafeKey(string $name): bool
    {
        if ($name === '' || $name === '.' || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, '..')) {
            return false;
        }
        return preg_match('/[\x00-\x1F\x7F]/', $name) !== 1;
    }

    private function readPath(string $name): string|false
    {
        if (!$this->isSafeKey($name)) {
            return false;
        }
        foreach ($this->readPaths as $path) {
            $target = $path . $name;
            if (is_file($target)) {
                return $target;
            }
        }
        return false;
    }

    public function get(string $name): string|false
    {
        $path = $this->readPath($name);
        return $path === false ? false : file_get_contents($path);
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        $path = $this->readPath($name);
        if ($path === false) {
            $this->errmsg = 'File not found';
            return false;
        }
        $length = filesize($path);
        if ($length === false) {
            $this->errmsg = 'Unable to read file';
            return false;
        }
        $start = is_array($range) ? max(0, intval($range[0])) : 0;
        $end = is_array($range) ? min($length - 1, intval($range[1])) : $length - 1;
        if ($end < $start) {
            return false;
        }
        $readBuffer = 1024 * 200;
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            $this->errmsg = 'Unable to read file';
            return false;
        }
        if ($start > 0) {
            fseek($handle, $start, 0);
        }
        $cur = $start;
        while (!feof($handle) && $cur <= $end) {
            echo fread($handle, min($readBuffer, ($end - $cur) + 1));
            $cur += $readBuffer;
            flush();
        }
        fclose($handle);
        return true;
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        if (!$this->isSafeKey($name)) {
            $this->errmsg = 'Invalid file name';
            return false;
        }
        return move_uploaded_file($tmpfile, $this->path . $name);
    }

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        if (!$this->isSafeKey($name)) {
            $this->errmsg = 'Invalid file name';
            return false;
        }
        return rename($tmpfile, $this->path . $name);
    }

    public function getinfo(string $name): array|false
    {
        $path = $this->readPath($name);
        if ($path === false) {
            return false;
        }
        $length = filesize($path);
        if ($length === false) {
            return false;
        }
        $result = ['length' => (int) $length, 'content-length' => (int) $length, 'content_type' => null];
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $type = $finfo !== false ? finfo_file($finfo, $path) : null;
            if ($finfo !== false) {
                finfo_close($finfo);
            }
            $result['content_type'] = $type;
        }
        return $result;
    }

    public function delete(string $name): bool
    {
        if (!$this->isSafeKey($name)) {
            return false;
        }
        $path = $this->readPath($name);
        return $path !== false && unlink($path);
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
