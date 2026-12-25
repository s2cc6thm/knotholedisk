<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

use RainbowDrive\Database\ConnectionInterface;

final class AuthContext
{
    private static ?self $current = null;

    public function __construct(
        private bool $admin = false,
        private bool $user = false,
        private int $userId = 0,
        private ?array $userRow = null,
        private string $adminUser = ''
    ) {
    }

    public static function setCurrent(self $context): void
    {
        self::$current = $context;
    }

    public static function current(): self
    {
        if (self::$current === null) {
            self::$current = new self();
        }
        return self::$current;
    }

    public static function detect(ConnectionInterface $db, array $conf, string $passwordHash): self
    {
        $admin = false;
        $user = false;
        $userId = 0;
        $userRow = null;
        $adminUser = '';

        $adminToken = SessionToken::readAdmin();
        if ($adminToken !== null) {
            $storedUser = self::cleanCredential($conf['admin_user'] ?? '');
            $storedPassword = self::cleanCredential($conf['admin_pwd'] ?? '');
            $identity = $storedUser . "\t" . $storedPassword;
            if (hash_equals($storedUser, $adminToken['user']) && SessionToken::verifyIdentity($identity, $adminToken['signature'], $passwordHash)) {
                $admin = true;
                $adminUser = $storedUser;
            }
        }

        $userToken = SessionToken::readUser();
        if ($userToken !== null) {
            $row = $db->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid' => $userToken['uid']]);
            if (is_array($row)) {
                $identity = (string) $row['username'] . "\t" . (string) $row['password'];
                if (SessionToken::verifyIdentity($identity, $userToken['signature'], $passwordHash)) {
                    if (intval($row['enable']) === 0 && !empty($row['ban_until']) && strtotime((string) $row['ban_until']) <= time()) {
                        $db->exec('UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid', [':uid' => intval($row['uid'])]);
                        $row['enable'] = 1;
                        $row['ban_until'] = null;
                    }
                    if (intval($row['enable']) === 1) {
                        $user = true;
                        $userId = intval($row['uid']);
                        $userRow = $row;
                    } elseif (session_status() === PHP_SESSION_ACTIVE) {
                        $_SESSION['user_block'] = true;
                    }
                }
            }
        }

        return new self($admin, $user, $userId, $userRow, $adminUser);
    }

    public function isAdmin(): bool
    {
        return $this->admin;
    }

    public function isUser(): bool
    {
        return $this->user;
    }

    public function isGuest(): bool
    {
        return !$this->admin && !$this->user;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function userRow(): ?array
    {
        return $this->userRow;
    }

    public function adminUser(): string
    {
        return $this->adminUser;
    }

    public function requireAdmin(?string $loginUrl = null): void
    {
        if ($this->admin) {
            return;
        }
        $this->deny($loginUrl ?? 'login.php');
    }

    public function requireUser(?string $loginUrl = null): void
    {
        if ($this->user) {
            return;
        }
        $this->deny($loginUrl ?? 'login.php');
    }

    private function deny(string $loginUrl): void
    {
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $isJson = (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest')
            || stripos($accept, 'application/json') !== false;
        if ($isJson) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(['code' => -1, 'msg' => '请先登录'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (!headers_sent()) {
            header('Location: ' . $loginUrl);
        }
        exit;
    }

    private static function cleanCredential(mixed $value): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) $value));
    }
}
