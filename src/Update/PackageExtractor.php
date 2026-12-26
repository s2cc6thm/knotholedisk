<?php

declare(strict_types=1);

namespace KnotholeDisk\Update;

use ZipArchive;

final class PackageExtractor
{
    private PackageDeployer $deployer;

    public function __construct(?array $protectedPaths = null)
    {
        $paths = $protectedPaths ?? UpdateConfig::protectedPaths();
        $normalized = [];
        foreach ($paths as $path) {
            $clean = trim(str_replace('\\', '/', (string) $path), '/');
            if ($clean !== '') {
                $normalized[] = strtolower($clean);
            }
        }
        $this->deployer = new PackageDeployer($normalized);
    }

    public function extract(string $zipPath, string $destDir, ?string &$error = null): array|false
    {
        if (!class_exists(ZipArchive::class)) {
            $error = UpdateError::ZIP_EXTENSION_MISSING;
            return false;
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $error = UpdateError::OPEN_ZIP_FAILED;
            return false;
        }

        $entries = [];
        $topLevelDirs = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            if ($rawName === false || $rawName === '') {
                continue;
            }
            $name = str_replace('\\', '/', $rawName);
            if ($this->hasUnsafePath($name)) {
                $zip->close();
                $error = UpdateError::ZIP_PATH_TRAVERSAL;
                return false;
            }
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                $unixMode = ($attr >> 16) & 0xFFFF;
                if (($unixMode & 0170000) === 0120000) {
                    $zip->close();
                    $error = UpdateError::ZIP_SYMLINK_NOT_ALLOWED;
                    return false;
                }
            }
            $entries[] = ['raw_name' => $rawName, 'name' => $name];
            $trimmed = trim($name, '/');
            if ($trimmed !== '') {
                $firstSlash = strpos($trimmed, '/');
                if ($firstSlash !== false) {
                    $topLevelDirs[substr($trimmed, 0, $firstSlash)] = true;
                } elseif (!str_ends_with($name, '/')) {
                    $topLevelDirs[''] = true;
                } else {
                    $topLevelDirs[$trimmed] = true;
                }
            }
        }

        $stripPrefix = '';
        if (count($topLevelDirs) === 1 && !isset($topLevelDirs[''])) {
            $singleRoot = (string) array_key_first($topLevelDirs);
            if ($singleRoot !== '') {
                $stripPrefix = $singleRoot . '/';
            }
        }

        $destRoot = rtrim($destDir, '/\\');
        $extracted = 0;
        $skipped = 0;
        foreach ($entries as $entry) {
            $relative = $entry['name'];
            if ($stripPrefix !== '') {
                if ($relative === $stripPrefix) {
                    continue;
                }
                if (str_starts_with($relative, $stripPrefix)) {
                    $relative = substr($relative, strlen($stripPrefix));
                }
            }
            $relative = ltrim($relative, '/');
            if ($relative === '') {
                continue;
            }
            if ($this->deployer->isProtected($relative)) {
                $skipped++;
                continue;
            }
            $targetPath = $destRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (str_ends_with($relative, '/')) {
                if (!is_dir($targetPath)) {
                    @mkdir($targetPath, 0775, true);
                }
                continue;
            }
            if (!$this->extractEntryStream($zip, $entry['raw_name'], $targetPath, $error)) {
                $zip->close();
                return false;
            }
            $extracted++;
        }

        $zip->close();
        return ['extracted' => $extracted, 'skipped' => $skipped];
    }

    public function deploy(string $sourceDir, string $destDir, string $backupDir, ?string &$error = null): array|false
    {
        return $this->deployer->deploy($sourceDir, $destDir, $backupDir, $error);
    }

    public function rollback(array $applied, string $destDir, string $backupDir): void
    {
        $this->deployer->rollback($applied, $destDir, $backupDir);
    }

    public function removeDirectory(string $dir): void
    {
        $this->deployer->removeDirectory($dir);
    }

    private function extractEntryStream(ZipArchive $zip, string $rawName, string $targetPath, ?string &$error): bool
    {
        $parentDir = dirname($targetPath);
        if (!is_dir($parentDir) && !@mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
            $error = UpdateError::CREATE_DIR_FAILED;
            return false;
        }
        $stream = $zip->getStream($rawName);
        if (!$stream) {
            $error = UpdateError::READ_ZIP_ENTRY_FAILED;
            return false;
        }
        $tmpTarget = $targetPath . '.upd.' . bin2hex(random_bytes(4));
        $out = @fopen($tmpTarget, 'wb');
        if (!$out) {
            fclose($stream);
            $error = UpdateError::WRITE_FILE_FAILED;
            return false;
        }
        while (!feof($stream)) {
            $buffer = fread($stream, 8192);
            if ($buffer === false || ($buffer !== '' && fwrite($out, $buffer) === false)) {
                fclose($out);
                fclose($stream);
                @unlink($tmpTarget);
                $error = UpdateError::WRITE_FILE_FAILED;
                return false;
            }
        }
        fclose($out);
        fclose($stream);
        if (!@rename($tmpTarget, $targetPath)) {
            $copied = @copy($tmpTarget, $targetPath);
            @unlink($tmpTarget);
            if (!$copied) {
                $error = UpdateError::REPLACE_FILE_FAILED;
                return false;
            }
        }
        return true;
    }

    private function hasUnsafePath(string $name): bool
    {
        if (str_contains($name, "\0") || str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:\//', $name) === 1) {
            return true;
        }
        foreach (explode('/', $name) as $segment) {
            if ($segment === '..') {
                return true;
            }
        }
        return false;
    }
}
