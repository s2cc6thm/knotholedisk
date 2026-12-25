<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\File\FileLimits;

final class DriveNameValidator
{
    public static function validate(string $name, string $label = '名称'): string
    {
        $name = trim($name);
        if ($name === '') {
            ApiHelper::fail($label . '不能为空', ApiCode::INVALID_PARAM->value);
        }
        if (preg_match('/[\\\\\/:*?"<>|]/', $name) || preg_match('/[\x00-\x1F]/', $name)) {
            ApiHelper::fail($label . '包含非法字符', ApiCode::INVALID_PARAM->value);
        }
        if (mb_strlen($name, 'UTF-8') > FileLimits::NAME_MAX_LENGTH) {
            ApiHelper::fail($label . '过长', ApiCode::INVALID_PARAM->value);
        }
        return $name;
    }
}
