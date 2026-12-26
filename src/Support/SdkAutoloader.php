<?php

declare(strict_types=1);

namespace KnotholeDisk\Support;

final class SdkAutoloader
{
    private const SDK_PREFIXES = ['OSS\\', 'Qcloud\\', 'Obs\\', 'Qiniu\\', 'Upyun\\'];

    private string $baseDir;

    public function __construct(string $baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;
    }

    public function register(): void
    {
        spl_autoload_register([$this, 'loadClass']);
    }

    public function loadClass(string $className): void
    {
        $matched = false;
        foreach (self::SDK_PREFIXES as $prefix) {
            if (str_starts_with($className, $prefix)) {
                $matched = true;
                break;
            }
        }
        if (!$matched) {
            return;
        }
        $filePath = $this->baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $className) . '.php';
        if (is_file($filePath)) {
            require_once $filePath;
        }
    }
}
