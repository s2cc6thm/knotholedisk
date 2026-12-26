<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage;

use Closure;
use InvalidArgumentException;
use KnotholeDisk\Storage\Driver\LocalStorage;
use KnotholeDisk\Storage\Driver\ObsStorage;
use KnotholeDisk\Storage\Driver\OssStorage;
use KnotholeDisk\Storage\Driver\QcloudStorage;
use KnotholeDisk\Storage\Driver\QiniuStorage;
use KnotholeDisk\Storage\Driver\RainyunStorage;
use KnotholeDisk\Storage\Driver\UpyunStorage;

final class StorageFactory
{
    private static array $customDrivers = [];

    public static function registerDriver(
        string $name,
        Closure $factory,
        ?Closure $configValidator = null,
        bool $isCloud = true,
        bool $supportsRange = false
    ): void {
        $normalized = self::normalizeName($name);
        if ($normalized === '') {
            throw new InvalidArgumentException('Storage driver name cannot be empty');
        }
        self::$customDrivers[$normalized] = [
            'factory' => $factory,
            'validator' => $configValidator,
            'isCloud' => $isCloud,
            'supportsRange' => $supportsRange,
        ];
    }

    public static function unregisterDriver(string $name): void
    {
        unset(self::$customDrivers[self::normalizeName($name)]);
    }

    public static function resetCustomDrivers(): void
    {
        self::$customDrivers = [];
    }

    public static function create(string $storage, array $conf): StorageInterface
    {
        $name = self::normalizeName($storage);
        if (isset(self::$customDrivers[$name])) {
            if (self::isConfigValid($name, $conf)) {
                $instance = (self::$customDrivers[$name]['factory'])($conf);
                if ($instance instanceof StorageInterface) {
                    return $instance;
                }
            }
            return new LocalStorage((string) ($conf['filepath'] ?? ''));
        }
        $driver = StorageDriver::tryFrom($name);
        if ($driver === null || !self::isConfigValid($name, $conf)) {
            $driver = StorageDriver::LOCAL;
        }
        $downfileConfig = [
            'downfile_type' => $conf['downfile_type'] ?? 0,
            'downfile_domain' => (string) ($conf['downfile_domain'] ?? ''),
            'downfile_protocol' => $conf['downfile_protocol'] ?? 0,
        ];
        return match ($driver) {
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
        $name = self::normalizeName($storage);
        if (isset(self::$customDrivers[$name])) {
            $validator = self::$customDrivers[$name]['validator'];
            return $validator === null ? true : (bool) $validator($conf);
        }
        return match (StorageDriver::tryFrom($name)) {
            StorageDriver::OSS => !empty($conf['oss_ak']) && !empty($conf['oss_sk']) && !empty($conf['oss_endpoint']) && !empty($conf['oss_bucket']),
            StorageDriver::QCLOUD => !empty($conf['qcloud_id']) && !empty($conf['qcloud_key']) && !empty($conf['qcloud_region']) && !empty($conf['qcloud_bucket']),
            StorageDriver::OBS => !empty($conf['obs_ak']) && !empty($conf['obs_sk']) && !empty($conf['obs_endpoint']) && !empty($conf['obs_bucket']),
            StorageDriver::UPYUN => !empty($conf['upyun_user']) && !empty($conf['upyun_pwd']) && !empty($conf['upyun_name']),
            StorageDriver::QINIU => !empty($conf['qiniu_ak']) && !empty($conf['qiniu_sk']) && !empty($conf['qiniu_bucket']),
            StorageDriver::RAINYUN => !empty($conf['rainyun_ak']) && !empty($conf['rainyun_sk']) && !empty($conf['rainyun_bucket']) && !empty($conf['rainyun_endpoint']),
            StorageDriver::LOCAL => true,
            default => false,
        };
    }

    public static function isCloud(array $conf): bool
    {
        $name = self::normalizeName((string) ($conf['storage'] ?? ''));
        if (isset(self::$customDrivers[$name])) {
            return (bool) self::$customDrivers[$name]['isCloud'];
        }
        $driver = StorageDriver::tryFrom($name);
        return $driver !== null && $driver->isCloud();
    }

    public static function isRangeSupported(array $conf): bool
    {
        $name = self::normalizeName((string) ($conf['storage'] ?? ''));
        if (isset(self::$customDrivers[$name])) {
            return (bool) self::$customDrivers[$name]['supportsRange'];
        }
        $driver = StorageDriver::tryFrom($name);
        return $driver !== null && $driver->supportsRange();
    }

    private static function normalizeName(string $name): string
    {
        return strtolower(trim($name));
    }
}
