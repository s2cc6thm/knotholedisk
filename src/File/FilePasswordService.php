<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use InvalidArgumentException;
use RainbowDrive\Database\ConnectionInterface;

final class FilePasswordService
{
    public function __construct(private ConnectionInterface $db)
    {
    }

    public static function hashForStorage(string $password): ?string
    {
        $trimmed = trim($password);
        if ($trimmed === '') {
            return null;
        }
        $length = strlen($trimmed);
        if ($length < FileLimits::PASSWORD_MIN_LENGTH || $length > FileLimits::PASSWORD_MAX_LENGTH) {
            throw new InvalidArgumentException('密码长度需在 4-64 位之间');
        }
        return password_hash($trimmed, PASSWORD_DEFAULT);
    }

    public static function prepareStored(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (self::isHashed($value) || preg_match('/^[a-f0-9]{32}$/i', $value) === 1) {
            return $value;
        }
        return password_hash($value, PASSWORD_DEFAULT);
    }

    public static function verify(string $input, ?string $stored): bool
    {
        if ($stored === null || $stored === '') {
            return true;
        }
        if (self::isHashed($stored)) {
            return password_verify($input, $stored);
        }
        if (preg_match('/^[a-f0-9]{32}$/i', $stored) === 1) {
            return hash_equals(strtolower($stored), md5($input));
        }
        return hash_equals($stored, $input);
    }

    public static function readablePassword(?string $stored): string
    {
        if ($stored === null || $stored === '' || self::isHashed($stored)) {
            return '';
        }
        return $stored;
    }

    public function updateSingle(array $fileRow, string $newPassword, string $oldPassword = ''): bool
    {
        $existing = (string) ($fileRow['pwd'] ?? '');
        if ($existing !== '' && !self::verify($oldPassword, $existing)) {
            throw new InvalidArgumentException('原密码错误');
        }
        $stored = self::hashForStorage($newPassword);
        return (new FileWriteRepository($this->db))->updatePassword(
            intval($fileRow['id'] ?? 0),
            intval($fileRow['uid'] ?? 0),
            $stored
        );
    }

    public function updateBatch(int $uid, array $fileIds, string $newPassword): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $fileIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return 0;
        }
        $stored = self::hashForStorage($newPassword);
        return (new FileWriteRepository($this->db))->updatePasswordBatch($uid, $ids, $stored);
    }

    private static function isHashed(string $value): bool
    {
        $info = password_get_info($value);
        return !empty($info['algo']);
    }
}
