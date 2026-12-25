<?php

declare(strict_types=1);

/*
 * 身份认证上下文值对象。
 * 鉴权失败时统一抛出 UnauthenticatedException，不直接输出 HTTP 响应或调用 exit，
 * 以便 CLI、API 与单元测试可干净捕获并复用。
 */

namespace RainbowDrive\Core;

use RainbowDrive\Database\ConnectionInterface;

final class AuthContext
{
    private static ?self $current = null;

    /**
     * @param array<string, mixed>|null $userRow
     */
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

    /**
     * @param array<string, mixed> $conf
     */
    public static function detect(
        ConnectionInterface $db,
        array $conf,
        string $passwordHash,
        ?SessionStoreInterface $session = null
    ): self {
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
                    } else {
                        ($session ?? App::session())->set('user_block', true);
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

    /**
     * @return array<string, mixed>|null
     */
    public function userRow(): ?array
    {
        return $this->userRow;
    }

    public function adminUser(): string
    {
        return $this->adminUser;
    }

    /**
     * @throws UnauthenticatedException
     */
    public function requireAdmin(?string $loginUrl = null): void
    {
        if ($this->admin) {
            return;
        }
        throw new UnauthenticatedException($loginUrl ?? 'login.php');
    }

    /**
     * @throws UnauthenticatedException
     */
    public function requireUser(?string $loginUrl = null): void
    {
        if ($this->user) {
            return;
        }
        throw new UnauthenticatedException($loginUrl ?? 'login.php');
    }

    private static function cleanCredential(mixed $value): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F]/', '', trim((string) $value));
    }
}
