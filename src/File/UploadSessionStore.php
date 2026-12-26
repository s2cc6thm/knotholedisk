<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\Core\SessionStoreInterface;

final class UploadSessionStore
{
    private SessionStoreInterface $session;

    public function __construct(
        private int $uid,
        SessionStoreInterface $session
    ) {
        $this->session = $session;
    }

    public function save(UploadSession $uploadSession): void
    {
        $key = $this->sessionKey($uploadSession);
        if ($key === '') {
            return;
        }
        $data = $uploadSession->toArray();
        $file = $this->stateFile($key);
        if ($file !== null) {
            @file_put_contents($file, (string) json_encode($data), LOCK_EX);
            $this->cleanStaleStates();
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (!is_array($sessions)) {
            $sessions = [];
        }
        $sessions[$key] = $data;
        $this->session->set('upload_sessions', $sessions);
    }

    public function load(string $key): ?UploadSession
    {
        $key = strtolower(trim($key));
        $file = $this->stateFile($key);
        if ($file !== null && is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                $data = json_decode($raw, true);
                if (is_array($data) && $this->matchesKey($data, $key)) {
                    return UploadSession::fromArray($data);
                }
            }
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (is_array($sessions) && isset($sessions[$key]) && is_array($sessions[$key])) {
            return UploadSession::fromArray($sessions[$key]);
        }
        return null;
    }

    public function clear(string $key): void
    {
        $key = strtolower(trim($key));
        $file = $this->stateFile($key);
        if ($file !== null && is_file($file)) {
            @unlink($file);
        }
        $sessions = $this->session->get('upload_sessions', []);
        if (is_array($sessions) && array_key_exists($key, $sessions)) {
            unset($sessions[$key]);
            $this->session->set('upload_sessions', $sessions);
        }
    }

    private function sessionKey(UploadSession $uploadSession): string
    {
        $key = $uploadSession->uploadId !== '' ? $uploadSession->uploadId : $uploadSession->hash;
        $key = strtolower(trim($key));
        if (preg_match('/^[0-9a-z]{32}$/', $key) !== 1) {
            return '';
        }
        return $key;
    }

    private function matchesKey(array $data, string $key): bool
    {
        $uploadId = strtolower((string) ($data['upload_id'] ?? ''));
        $hash = strtolower((string) ($data['hash'] ?? ''));
        return ($uploadId !== '' && $uploadId === $key) || ($uploadId === '' && $hash === $key);
    }

    private function stateFile(string $key): ?string
    {
        if (preg_match('/^[0-9a-z]{32}$/i', $key) !== 1) {
            return null;
        }
        $owner = $this->uid > 0
            ? 'u' . $this->uid
            : 's' . preg_replace('/[^a-zA-Z0-9]/', '', $this->session->id());
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'chupload_' . $owner . '_' . strtolower($key) . '.json';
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
