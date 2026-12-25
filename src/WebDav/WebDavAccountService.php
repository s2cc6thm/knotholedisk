<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use InvalidArgumentException;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FolderRepository;
use RuntimeException;

final class WebDavAccountService
{
    public function __construct(
        private WebDavAccountRepository $accounts,
        private FolderRepository $folders,
        private int $uid
    ) {
    }

    public function listAccounts(): array
    {
        return $this->accounts->listByUid($this->uid);
    }

    public function folderOptions(): array
    {
        $folders = $this->folders->listAllForLabel($this->uid);
        $map = [];
        foreach ($folders as $folder) {
            $map[intval($folder['folder_id'])] = $folder;
        }
        $options = [];
        foreach ($folders as $folder) {
            $parts = [(string) $folder['name']];
            $parentId = intval($folder['parent_id']);
            $guard = 0;
            while ($parentId > 0 && isset($map[$parentId]) && $guard < FileLimits::FOLDER_PATH_MAX_DEPTH) {
                array_unshift($parts, (string) $map[$parentId]['name']);
                $parentId = intval($map[$parentId]['parent_id']);
                $guard++;
            }
            $options[] = ['folder_id' => intval($folder['folder_id']), 'label' => implode('/', $parts)];
        }
        return $options;
    }

    public function createAccount(string $name, int $rootFolderId): array
    {
        $name = trim($name);
        $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
        if ($name === '' || $nameLength > FileLimits::WEBDAV_NAME_MAX_LENGTH) {
            throw new InvalidArgumentException('请填写名称并选择有效的同步目录。');
        }
        if ($rootFolderId < 0 || ($rootFolderId > 0 && !is_array($this->folders->findById($rootFolderId, $this->uid)))) {
            throw new InvalidArgumentException('请填写名称并选择有效的同步目录。');
        }
        $password = bin2hex(random_bytes(FileLimits::WEBDAV_PASSWORD_BYTES));
        $username = 'wdav' . $this->uid . bin2hex(random_bytes(FileLimits::WEBDAV_USERNAME_BYTES));
        $id = $this->accounts->create(
            $this->uid,
            $name,
            $username,
            password_hash($password, PASSWORD_DEFAULT),
            $rootFolderId
        );
        if ($id === false) {
            throw new RuntimeException('创建失败，请稍后重试。');
        }
        return ['id' => $id, 'username' => $username, 'password' => $password];
    }

    public function rotatePassword(int $accountId): array
    {
        if (!is_array($this->accounts->findById($accountId, $this->uid))) {
            throw new InvalidArgumentException('连接不存在或操作无效。');
        }
        $password = bin2hex(random_bytes(FileLimits::WEBDAV_PASSWORD_BYTES));
        $this->accounts->updatePasswordHash($accountId, $this->uid, password_hash($password, PASSWORD_DEFAULT));
        return ['id' => $accountId, 'password' => $password];
    }

    public function toggleAccount(int $accountId): void
    {
        $account = $this->accounts->findById($accountId, $this->uid);
        if (!is_array($account)) {
            throw new InvalidArgumentException('连接不存在或操作无效。');
        }
        $enabled = intval($account['enabled'] ?? 0) === 1 ? 0 : 1;
        $this->accounts->setEnabled($accountId, $this->uid, $enabled);
    }

    public function deleteAccount(int $accountId): void
    {
        if (!is_array($this->accounts->findById($accountId, $this->uid))) {
            throw new InvalidArgumentException('连接不存在或操作无效。');
        }
        $this->accounts->delete($accountId, $this->uid);
    }
}
