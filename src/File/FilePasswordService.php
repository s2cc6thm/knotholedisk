<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use InvalidArgumentException;
use KnotholeDisk\Database\ConnectionInterface;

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
        if (self::isHashed($value)) {
            return $value;
        }
        return self::hashForStorage($value);
    }

    public static function verify(string $input, ?string $stored): bool
    {
        if ($stored === null || $stored === '') {
            return true;
        }
        return self::isHashed($stored) && password_verify($input, $stored);
    }

    public function updateSingle(FileRecord $fileRow, string $newPassword, string $oldPassword = ''): bool
    {
        $existing = $fileRow->pwd ?? '';
        if ($existing !== '' && !self::verify($oldPassword, $existing)) {
            throw new InvalidArgumentException('原密码错误');
        }
        $stored = self::hashForStorage($newPassword);
        return (new FileWriteRepository($this->db))->updatePassword($fileRow->id, $fileRow->uid, $stored);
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
