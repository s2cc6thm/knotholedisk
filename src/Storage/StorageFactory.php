<?php

declare(strict_types=1);

namespace RainbowDrive\Storage;

use RainbowDrive\Storage\Driver\AceStorage;
use RainbowDrive\Storage\Driver\LocalStorage;
use RainbowDrive\Storage\Driver\ObsStorage;
use RainbowDrive\Storage\Driver\OssStorage;
use RainbowDrive\Storage\Driver\QcloudStorage;
use RainbowDrive\Storage\Driver\QiniuStorage;
use RainbowDrive\Storage\Driver\RainyunStorage;
use RainbowDrive\Storage\Driver\SaeStorage;
use RainbowDrive\Storage\Driver\UpyunStorage;

final class StorageFactory
{
    public static function create(string $storage, array $conf): StorageInterface
    {
        $driver = StorageDriver::tryFrom($storage);
        if ($driver === null || !self::isConfigValid($driver->value, $conf)) {
            $driver = StorageDriver::LOCAL;
        }
        $downfileConfig = [
            'downfile_type' => $conf['downfile_type'] ?? 0,
            'downfile_domain' => (string) ($conf['downfile_domain'] ?? ''),
            'downfile_protocol' => $conf['downfile_protocol'] ?? 0,
        ];
        return match ($driver) {
            StorageDriver::SAE => new SaeStorage((string) ($conf['storagename'] ?? '')),
            StorageDriver::ACE => new AceStorage((string) ($conf['storagename'] ?? '')),
            StorageDriver::OSS => new OssStorage([
                'accessKeyId' => (string) ($conf['oss_ak'] ?? ''),
                'accessKeySecret' => (string) ($conf['oss_sk'] ?? ''),
                'endpoint' => (string) ($conf['oss_endpoint'] ?? ''),
                'bucket' => (string) ($conf['oss_bucket'] ?? ''),
            ] + $downfileConfig),
            StorageDriver::QCLOUD => new QcloudStorage([
                'secretId' => (string) ($conf['qcloud_id'] ?? ''),
                'secretKey' => (string) ($conf['qcloud_key'] ?? ''),
                'region' => (string) ($conf['qcloud_region'] ?? ''),
                'bucket' => (string) ($conf['qcloud_bucket'] ?? ''),
            ] + $downfileConfig),
            StorageDriver::OBS => new ObsStorage([
                'accessKey' => (string) ($conf['obs_ak'] ?? ''),
                'secretKey' => (string) ($conf['obs_sk'] ?? ''),
                'endpoint' => (string) ($conf['obs_endpoint'] ?? ''),
                'bucket' => (string) ($conf['obs_bucket'] ?? ''),
            ] + $downfileConfig),
            StorageDriver::UPYUN => new UpyunStorage([
                'operatorName' => (string) ($conf['upyun_user'] ?? ''),
                'operatorPwd' => (string) ($conf['upyun_pwd'] ?? ''),
                'serviceName' => (string) ($conf['upyun_name'] ?? ''),
            ] + $downfileConfig),
            StorageDriver::QINIU => new QiniuStorage([
                'accessKey' => (string) ($conf['qiniu_ak'] ?? ''),
                'secretKey' => (string) ($conf['qiniu_sk'] ?? ''),
                'bucket' => (string) ($conf['qiniu_bucket'] ?? ''),
                'domain' => (string) ($conf['qiniu_domain'] ?? ''),
            ] + $downfileConfig),
            StorageDriver::RAINYUN => new RainyunStorage([
                'accessKey' => (string) ($conf['rainyun_ak'] ?? ''),
                'secretKey' => (string) ($conf['rainyun_sk'] ?? ''),
                'bucket' => (string) ($conf['rainyun_bucket'] ?? ''),
                'endpoint' => (string) ($conf['rainyun_endpoint'] ?? ''),
            ] + $downfileConfig),
            default => new LocalStorage((string) ($conf['filepath'] ?? '')),
        };
    }

    public static function isConfigValid(string $storage, array $conf): bool
    {
        return match (StorageDriver::tryFrom($storage)) {
            StorageDriver::OSS => !empty($conf['oss_ak']) && !empty($conf['oss_sk']) && !empty($conf['oss_endpoint']) && !empty($conf['oss_bucket']),
            StorageDriver::QCLOUD => !empty($conf['qcloud_id']) && !empty($conf['qcloud_key']) && !empty($conf['qcloud_region']) && !empty($conf['qcloud_bucket']),
            StorageDriver::OBS => !empty($conf['obs_ak']) && !empty($conf['obs_sk']) && !empty($conf['obs_endpoint']) && !empty($conf['obs_bucket']),
            StorageDriver::UPYUN => !empty($conf['upyun_user']) && !empty($conf['upyun_pwd']) && !empty($conf['upyun_name']),
            StorageDriver::QINIU => !empty($conf['qiniu_ak']) && !empty($conf['qiniu_sk']) && !empty($conf['qiniu_bucket']),
            StorageDriver::RAINYUN => !empty($conf['rainyun_ak']) && !empty($conf['rainyun_sk']) && !empty($conf['rainyun_bucket']) && !empty($conf['rainyun_endpoint']),
            StorageDriver::LOCAL, StorageDriver::SAE, StorageDriver::ACE => true,
            default => false,
        };
    }

    public static function isCloud(array $conf): bool
    {
        $driver = StorageDriver::tryFrom((string) ($conf['storage'] ?? ''));
        return $driver !== null && $driver->isCloud();
    }

    public static function isRangeSupported(array $conf): bool
    {
        $driver = StorageDriver::tryFrom((string) ($conf['storage'] ?? ''));
        return $driver !== null && $driver->supportsRange();
    }
}
