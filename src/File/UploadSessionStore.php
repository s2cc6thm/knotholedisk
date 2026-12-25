<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class UploadSessionStore
{
    public function __construct(private int $uid)
    {
    }

    public function save(string $hash, array $data): void
    {
        $file = $this->stateFile($hash);
        if ($file !== null) {
            @file_put_contents($file, (string) json_encode($data), LOCK_EX);
            $this->cleanStaleStates();
        }
        $this->ensureSessionStarted();
        $_SESSION['upload_sessions'][$hash] = $data;
        $_SESSION['upload'] = $data;
    }

    public function load(string $hash): ?array
    {
        $file = $this->stateFile($hash);
        if ($file !== null && is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $data = json_decode($raw, true);
                if (is_array($data) && ($data['hash'] ?? '') === $hash) {
                    return $data;
                }
            }
        }
        $this->ensureSessionStarted();
        if (isset($_SESSION['upload_sessions'][$hash]) && is_array($_SESSION['upload_sessions'][$hash])) {
            return $_SESSION['upload_sessions'][$hash];
        }
        if (isset($_SESSION['upload']) && is_array($_SESSION['upload']) && ($_SESSION['upload']['hash'] ?? '') === $hash) {
            return $_SESSION['upload'];
        }
        return null;
    }

    public function clear(string $hash): void
    {
        $file = $this->stateFile($hash);
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
        $this->ensureSessionStarted();
        unset($_SESSION['upload_sessions'][$hash]);
        if (isset($_SESSION['upload']) && is_array($_SESSION['upload']) && ($_SESSION['upload']['hash'] ?? '') === $hash) {
            unset($_SESSION['upload']);
        }
    }

    private function ensureSessionStarted(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }
    }

    private function stateFile(string $hash): ?string
    {
        if (preg_match('/^[0-9a-z]{32}$/i', $hash) !== 1) {
            return null;
        }
        $this->ensureSessionStarted();
        $owner = $this->uid > 0
            ? 'u' . $this->uid
            : 's' . preg_replace('/[^a-zA-Z0-9]/', '', (string) session_id());
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chupload_' . $owner . '_' . $hash . '.json';
    }

    private function cleanStaleStates(): void
    {
        if (random_int(1, 40) !== 1) {
            return;
        }
        $files = @glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chupload_*.json');
        if (!is_array($files)) {
            return;
        }
        $expire = time() - 86400;
        foreach ($files as $file) {
            $mtime = @filemtime($file);
            if ($mtime !== false && $mtime < $expire) {
                @unlink($file);
            }
        }
    }
}
