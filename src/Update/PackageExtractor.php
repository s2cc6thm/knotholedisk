<?php

declare(strict_types=1);

namespace RainbowDrive\Update;

use ZipArchive;

final class PackageExtractor
{
    private array $protectedPaths;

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
        $this->protectedPaths = $normalized;
    }

    public function extract(string $zipPath, string $destDir, ?string &$error = null): array|false
    {
        if (!class_exists(ZipArchive::class)) {
            $error = 'zip_extension_missing';
            return false;
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $error = 'open_zip_failed';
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
                $error = 'zip_path_traversal';
                return false;
            }

            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX) {
                $unixMode = ($attr >> 16) & 0xFFFF;
                if (($unixMode & 0170000) === 0120000) {
                    $zip->close();
                    $error = 'zip_symlink_not_allowed';
                    return false;
                }
            }

            $entries[] = [
                'index' => $i,
                'raw_name' => $rawName,
                'name' => $name,
            ];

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

            if ($this->isProtected($relative)) {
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

            $parentDir = dirname($targetPath);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
                $zip->close();
                $error = 'create_dir_failed';
                return false;
            }

            $stream = $zip->getStream($entry['raw_name']);
            if (!$stream) {
                $zip->close();
                $error = 'read_zip_entry_failed';
                return false;
            }

            $tmpTarget = $targetPath . '.upd.' . bin2hex(random_bytes(4));
            $out = @fopen($tmpTarget, 'wb');
            if (!$out) {
                fclose($stream);
                $zip->close();
                $error = 'write_file_failed';
                return false;
            }

            while (!feof($stream)) {
                $buffer = fread($stream, 8192);
                if ($buffer === false) {
                    fclose($out);
                    fclose($stream);
                    @unlink($tmpTarget);
                    $zip->close();
                    $error = 'read_zip_stream_failed';
                    return false;
                }
                if ($buffer !== '' && fwrite($out, $buffer) === false) {
                    fclose($out);
                    fclose($stream);
                    @unlink($tmpTarget);
                    $zip->close();
                    $error = 'write_file_failed';
                    return false;
                }
            }

            fclose($out);
            fclose($stream);

            if (!@rename($tmpTarget, $targetPath)) {
                $copied = @copy($tmpTarget, $targetPath);
                @unlink($tmpTarget);
                if (!$copied) {
                    $zip->close();
                    $error = 'replace_file_failed';
                    return false;
                }
            }

            $extracted++;
        }

        $zip->close();

        return [
            'extracted' => $extracted,
            'skipped' => $skipped,
        ];
    }

    public function deploy(string $sourceDir, string $destDir, string $backupDir, ?string &$error = null): array|false
    {
        $sourceRoot = rtrim($sourceDir, '/\\');
        $destRoot = rtrim($destDir, '/\\');
        $backupRoot = rtrim($backupDir, '/\\');

        if (!is_dir($sourceRoot)) {
            $error = 'staging_dir_missing';
            return false;
        }

        $applied = [];
        foreach ($this->collectFiles($sourceRoot) as $relative) {
            if ($this->isProtected($relative)) {
                continue;
            }

            $relativeOs = str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $source = $sourceRoot . DIRECTORY_SEPARATOR . $relativeOs;
            $target = $destRoot . DIRECTORY_SEPARATOR . $relativeOs;
            $backup = $backupRoot . DIRECTORY_SEPARATOR . $relativeOs;

            $parentDir = dirname($target);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0775, true) && !is_dir($parentDir)) {
                $error = 'create_dir_failed:' . $relative;
                $this->rollback($applied, $destRoot, $backupRoot);
                return false;
            }

            $existed = is_file($target);
            if ($existed) {
                $backupParent = dirname($backup);
                if (!is_dir($backupParent) && !@mkdir($backupParent, 0775, true) && !is_dir($backupParent)) {
                    $error = 'create_backup_dir_failed:' . $relative;
                    $this->rollback($applied, $destRoot, $backupRoot);
                    return false;
                }
                if (!@copy($target, $backup)) {
                    $error = 'backup_file_failed:' . $relative;
                    $this->rollback($applied, $destRoot, $backupRoot);
                    return false;
                }
            }

            $tmpTarget = $target . '.upd.' . bin2hex(random_bytes(4));
            if (!@copy($source, $tmpTarget)) {
                @unlink($tmpTarget);
                if ($existed) {
                    @unlink($backup);
                }
                $error = 'stage_copy_failed:' . $relative;
                $this->rollback($applied, $destRoot, $backupRoot);
                return false;
            }

            if (!@rename($tmpTarget, $target)) {
                @unlink($tmpTarget);
                if ($existed) {
                    @unlink($backup);
                }
                $error = 'replace_file_failed:' . $relative;
                $this->rollback($applied, $destRoot, $backupRoot);
                return false;
            }

            $applied[] = [
                'relative' => $relative,
                'existed' => $existed,
            ];
        }

        return [
            'deployed' => count($applied),
            'files' => $applied,
        ];
    }

    public function rollback(array $applied, string $destDir, string $backupDir): void
    {
        $destRoot = rtrim($destDir, '/\\');
        $backupRoot = rtrim($backupDir, '/\\');

        foreach (array_reverse($applied) as $item) {
            $relative = (string) ($item['relative'] ?? '');
            if ($relative === '') {
                continue;
            }
            $relativeOs = str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $target = $destRoot . DIRECTORY_SEPARATOR . $relativeOs;
            if (!empty($item['existed'])) {
                $backup = $backupRoot . DIRECTORY_SEPARATOR . $relativeOs;
                if (is_file($backup)) {
                    @copy($backup, $target);
                }
            } else {
                @unlink($target);
            }
        }
    }

    public function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    private function collectFiles(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
        );
        $prefixLength = strlen($root) + 1;
        foreach ($iterator as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($item->getPathname(), $prefixLength));
            if ($relative !== '') {
                $files[] = $relative;
            }
        }
        sort($files);

        return $files;
    }

    private function hasUnsafePath(string $name): bool
    {
        if (str_contains($name, "\0")) {
            return true;
        }
        if (str_starts_with($name, '/') || preg_match('/^[a-zA-Z]:\//', $name)) {
            return true;
        }

        $segments = explode('/', $name);
        foreach ($segments as $segment) {
            if ($segment === '..') {
                return true;
            }
        }

        return false;
    }

    private function isProtected(string $relativePath): bool
    {
        $normalized = strtolower(trim($relativePath, '/'));
        foreach ($this->protectedPaths as $protected) {
            if ($normalized === $protected || str_starts_with($normalized, $protected . '/')) {
                return true;
            }
        }

        return false;
    }
}
