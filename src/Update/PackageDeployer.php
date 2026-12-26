<?php

declare(strict_types=1);

namespace KnotholeDisk\Update;

use RecursiveDirectoryIterator;
use FilesystemIterator;
use RecursiveIteratorIterator;

final class PackageDeployer
{
    public function __construct(private array $protectedPaths)
    {
    }

    public function deploy(string $sourceDir, string $destDir, string $backupDir, ?string &$error = null): array|false
    {
        $sourceRoot = rtrim($sourceDir, '/\\');
        $destRoot = rtrim($destDir, '/\\');
        $backupRoot = rtrim($backupDir, '/\\');

        if (!is_dir($sourceRoot)) {
            $error = UpdateError::STAGING_DIR_MISSING;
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
                $error = UpdateError::CREATE_DIR_FAILED . ':' . $relative;
                $this->rollback($applied, $destRoot, $backupRoot);
                return false;
            }

            $existed = is_file($target);
            if ($existed) {
                $backupParent = dirname($backup);
                if (!is_dir($backupParent) && !@mkdir($backupParent, 0775, true) && !is_dir($backupParent)) {
                    $error = UpdateError::CREATE_BACKUP_DIR_FAILED . ':' . $relative;
                    $this->rollback($applied, $destRoot, $backupRoot);
                    return false;
                }
                if (!@copy($target, $backup)) {
                    $error = UpdateError::BACKUP_FILE_FAILED . ':' . $relative;
                    $this->rollback($applied, $destRoot, $backupRoot);
                    return false;
                }
            }

            $tmpTarget = $target . '.upd.' . bin2hex(random_bytes(4));
            if (!@copy($source, $tmpTarget) || !@rename($tmpTarget, $target)) {
                @unlink($tmpTarget);
                if ($existed) {
                    @unlink($backup);
                }
                $error = UpdateError::REPLACE_FILE_FAILED . ':' . $relative;
                $this->rollback($applied, $destRoot, $backupRoot);
                return false;
            }

            $applied[] = ['relative' => $relative, 'existed' => $existed];
        }

        return ['deployed' => count($applied), 'files' => $applied];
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
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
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

    public function isProtected(string $relativePath): bool
    {
        $normalized = strtolower(trim($relativePath, '/'));
        foreach ($this->protectedPaths as $protected) {
            if ($normalized === $protected || str_starts_with($normalized, $protected . '/')) {
                return true;
            }
        }
        return false;
    }

    private function collectFiles(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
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
}
