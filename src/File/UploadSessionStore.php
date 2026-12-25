<?php

declare(strict_types=1);

/* 分片/直传上传会话持久化存储：同时写入临时文件与注入的 SessionStore，兼容多进程与单测环境。 */

namespace RainbowDrive\File;

use RainbowDrive\Core\NativeSessionStore;
use RainbowDrive\Core\SessionStoreInterface;

final class UploadSessionStore
{
    private SessionStoreInterface $session;

    public function __construct(
        private int $uid,
        ?SessionStoreInterface $session = null
    ) {
        $this->session = $session ?? new NativeSessionStore(autoStart: true);
    }

    public function save(UploadSession $uploadSession): void
    {
        $data = $uploadSession->toArray();
        $hash = $uploadSession->hash;
        $file = $this->stateFile($hash);
        if ($file !== null) {
            @file_put_contents($file, (string) json_encode($data), LOCK_EX);
            $this->cleanStaleStates();
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (!is_array($sessions)) {
            $sessions = [];
        }
        $sessions[$hash] = $data;
        $this->session->set('upload_sessions', $sessions);
        $this->session->set('upload', $data);
    }

    public function load(string $hash): ?UploadSession
    {
        $file = $this->stateFile($hash);
        if ($file !== null && is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $data = json_decode($raw, true);
                if (is_array($data) && ($data['hash'] ?? '') === $hash) {
                    return UploadSession::fromArray($data);
                }
            }
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (is_array($sessions) && isset($sessions[$hash]) && is_array($sessions[$hash])) {
            return UploadSession::fromArray($sessions[$hash]);
        }
        $latest = $this->session->get('upload');
        if (is_array($latest) && ($latest['hash'] ?? '') === $hash) {
            return UploadSession::fromArray($latest);
        }
        return null;
    }

    public function clear(string $hash): void
    {
        $file = $this->stateFile($hash);
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (is_array($sessions) && array_key_exists($hash, $sessions)) {
            unset($sessions[$hash]);
            $this->session->set('upload_sessions', $sessions);
        }
        $latest = $this->session->get('upload');
        if (is_array($latest) && ($latest['hash'] ?? '') === $hash) {
            $this->session->remove('upload');
        }
    }

    private function stateFile(string $hash): ?string
    {
        if (preg_match('/^[0-9a-z]{32}$/i', $hash) !== 1) {
            return null;
        }
        $owner = $this->uid > 0
            ? 'u' . $this->uid
            : 's' . preg_replace('/[^a-zA-Z0-9]/', '', $this->session->id());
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
