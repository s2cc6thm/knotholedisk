<?php

declare(strict_types=1);

namespace RainbowDrive\Storage;

enum StorageDriver: string
{
    case LOCAL = 'local';
    case SAE = 'sae';
    case ACE = 'ace';
    case OSS = 'oss';
    case QCLOUD = 'qcloud';
    case OBS = 'obs';
    case UPYUN = 'upyun';
    case QINIU = 'qiniu';
    case RAINYUN = 'rainyun';

    public function isCloud(): bool
    {
        return match ($this) {
            self::OSS, self::QCLOUD, self::OBS, self::UPYUN, self::QINIU, self::RAINYUN => true,
            default => false,
        };
    }

    public function supportsRange(): bool
    {
        return match ($this) {
            self::LOCAL, self::OSS, self::QCLOUD, self::OBS, self::QINIU, self::RAINYUN => true,
            default => false,
        };
    }
}
