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
}
