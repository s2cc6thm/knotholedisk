<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

final class FileNameHelper
{
    public static function isValidName(string $name): bool
    {
        $trimmed = trim($name);
        return $trimmed !== '' && preg_match('/[\\\\\/:*?"<>|]/', $trimmed) !== 1;
    }

    public static function hasControlCharacters(string $name): bool
    {
        return preg_match('/[\x00-\x1F]/', $name) === 1;
    }

    public static function isWithinLength(string $name, int $maxLength = FileLimits::NAME_MAX_LENGTH): bool
    {
        return mb_strlen($name, 'UTF-8') <= $maxLength;
    }
}
