<?php

declare(strict_types=1);

namespace RainbowDrive\Core;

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

    public static function detect(object $db, array $conf, string $passwordHash): self
    {
        $admin = false;
        $user = false;
        $userId = 0;
        $userRow = null;
        $adminUser = '';

        if (isset($_COOKIE['admin_token'])) {
            $token = \authcode(\daddslashes((string) $_COOKIE['admin_token']), 'DECODE', SYS_KEY);
            if ($token) {
                $parts = explode("\t", (string) $token);
                if (count($parts) === 3) {
                    [, $sid, $expiretime] = $parts;
                    $storedUser = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($conf['admin_user'] ?? '')));
                    $storedPassword = preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) ($conf['admin_pwd'] ?? '')));
                    $session = md5($storedUser . $storedPassword . $passwordHash);
                    if (\hash_equals($session, (string) $sid) && (int) $expiretime > time()) {
                        $admin = true;
                        $adminUser = $storedUser;
                    }
                }
            }
        }

        if (isset($_COOKIE['user_token'])) {
            $token = \authcode(\daddslashes((string) $_COOKIE['user_token']), 'DECODE', SYS_KEY);
            if ($token) {
                $parts = explode("\t", (string) $token);
                if (count($parts) !== 3) {
                    $parts = [0, '', 0];
                }
                [$cookieUid, $sid, $expiretime] = $parts;
                $row = $db->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => (int) $cookieUid]);
                if ($row) {
                    $userId = intval($row['uid']);
                    $userRow = $row;
                    if (intval($row['enable']) === 0 && !empty($row['ban_until']) && strtotime((string) $row['ban_until']) <= time()) {
                        $db->exec("UPDATE pre_user SET enable=1, ban_until=NULL WHERE uid=:uid", [':uid' => intval($row['uid'])]);
                        $row['enable'] = 1;
                        $row['ban_until'] = null;
                        $userRow = $row;
                    }
                    $session = md5($row['username'] . $row['password'] . $passwordHash);
                    if (\hash_equals($session, (string) $sid) && (int) $expiretime > time()) {
                        if (intval($row['enable']) === 1) {
                            $user = true;
                        } else {
                            $_SESSION['user_block'] = true;
                        }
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

    public function legacyGlobals(): array
    {
        return [
            'islogin' => $this->admin ? 1 : 0,
            'islogin2' => $this->user ? 1 : 0,
            'uid' => $this->userId,
            'userrow' => $this->userRow,
        ];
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
        $isJson = (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest')
            || stripos($accept, 'application/json') !== false;
        if ($isJson) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=UTF-8');
            }
            exit(json_encode(['code' => -1, 'msg' => '请先登录'], JSON_UNESCAPED_UNICODE));
        }
        if (!headers_sent()) {
            header('Location: ' . $loginUrl);
        } else {
            echo '<script>window.location.href=' . json_encode($loginUrl) . ';</script>';
        }
        exit;
    }
}
