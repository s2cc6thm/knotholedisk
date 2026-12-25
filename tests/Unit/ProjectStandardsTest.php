<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class ProjectStandardsTest extends TestCase
{
    private const SKIP_DIRS = [
        '.git',
        'vendor',
        'node_modules',
        'storage',
        'file',
        'private_uploads',
        'includes/Qcloud',
        'includes/Obs',
        'includes/OSS',
        'includes/Qiniu',
        'includes/Upyun',
        'includes/vendor',
    ];

    private const SKIP_FILES = [
        'config.php',
        'config.example.php',
        'tests/Unit/ProjectStandardsTest.php',
    ];

    private const VENDOR_ASSETS = [
        'ckplayer.css',
        'layer-theme.css',
        'bootstrap-table.css',
        'ckplayer.min.js',
        'qrcode.min.js',
        'spark-md5.min.js',
    ];

    public function testOwnPhpFilesFollowProjectStandards(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        foreach ($this->collect('php') as $relative => $path) {
            $content = (string) file_get_contents($path);
            $lines = explode("\n", $content);
            if (!str_contains($content, 'declare(strict_types=1);')) {
                $violations[] = $relative . ': missing strict_types';
            }
            foreach (token_get_all($content) as $token) {
                if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    $violations[] = $relative . ':' . $token[2] . ': comment';
                    break;
                }
                if (is_array($token) && $token[0] === T_GLOBAL) {
                    $violations[] = $relative . ':' . $token[2] . ': global keyword is forbidden';
                    break;
                }
            }
            if (str_contains($content, '$GLOBALS[')) {
                $violations[] = $relative . ': $GLOBALS access is forbidden';
            }
            if (str_starts_with($relative, 'src/') && preg_match('/\bobject\s+\$db\b/', $content) === 1) {
                $violations[] = $relative . ': use ConnectionInterface instead of object $db';
            }
            if (preg_match('/(?<!->)(?<!::)(?<!function )\bextract\s*\(/i', $content) === 1) {
                $violations[] = $relative . ': extract() is forbidden';
            }
            foreach (['includes/common.php', 'includes/header.php', 'includes/footer.php', 'includes/version.php', 'includes/update_config.php', 'includes/lib/'] as $legacy) {
                if (str_contains($content, $legacy)) {
                    $violations[] = $relative . ': legacy reference ' . $legacy;
                }
            }
            if ($relative !== 'src/Support/Asset.php' && str_contains($content, 'zstatic.net')) {
                $violations[] = $relative . ': hardcoded CDN URL';
            }
            $allowEmailInlineStyles = $relative === 'src/Mail/VerifyCodeTemplate.php';
            if (!$allowEmailInlineStyles && preg_match('/<style[\s>]/i', $content) === 1) {
                $violations[] = $relative . ': inline style block';
            }
            if (preg_match('/<script(?![^>]*\bsrc=)(?![^>]*application\/json)[^>]*>/i', $content) === 1) {
                $violations[] = $relative . ': inline script block';
            }
            if (!$allowEmailInlineStyles && preg_match('/\sstyle\s*=\s*["\']/i', $content) === 1) {
                $violations[] = $relative . ': inline style attribute';
            }
            if (preg_match_all('/View::(?:render|page|admin)\(\s*[\'"]([a-zA-Z0-9_\/\-]+)[\'"]\s*(?:,|\))/', $content, $matches) > 0) {
                foreach ($matches[1] as $tpl) {
                    $tplFile = $root . '/templates/' . $tpl . '.php';
                    if (!is_file($tplFile)) {
                        $violations[] = $relative . ': missing template ' . $tpl;
                    }
                }
            }
            if (count($lines) > 320) {
                $violations[] = $relative . ': too long (' . count($lines) . ' lines)';
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }
        $this->assertSame([], array_slice($violations, 0, 50), implode("\n", array_slice($violations, 0, 50)));
    }

    public function testOwnJavaScriptAndCssFollowProjectStandards(): void
    {
        $violations = [];
        foreach ($this->collect('js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            $lines = explode("\n", $content);
            foreach ($lines as $index => $line) {
                $trimmed = trim($line);
                if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '/*') || str_starts_with($trimmed, '*')) {
                    $violations[] = $relative . ':' . ($index + 1) . ': comment';
                    break;
                }
            }
            if (count($lines) > 320) {
                $violations[] = $relative . ': too long (' . count($lines) . ' lines)';
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }
        foreach ($this->collect('css') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            $lines = explode("\n", $content);
            if (str_contains($content, '/*')) {
                $violations[] = $relative . ': comment';
            }
            if (preg_match_all('/@import\s+url\([\'"]?([^\'")]+)[\'"]?\)/i', $content, $matches) > 0) {
                foreach ($matches[1] as $importRel) {
                    if (str_starts_with($importRel, 'http://') || str_starts_with($importRel, 'https://')) {
                        continue;
                    }
                    $resolved = dirname($path) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $importRel);
                    if (!is_file($resolved)) {
                        $violations[] = $relative . ': broken @import ' . $importRel;
                    }
                }
            }
            if (count($lines) > 360) {
                $violations[] = $relative . ': too long (' . count($lines) . ' lines)';
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }
        $this->assertSame([], array_slice($violations, 0, 50), implode("\n", array_slice($violations, 0, 50)));
    }

    private function assertCleanWhitespace(string $relative, array $lines, array &$violations): void
    {
        $blankRun = 0;
        foreach ($lines as $index => $line) {
            if ($line !== '' && trim($line) === '') {
                $violations[] = $relative . ':' . ($index + 1) . ': whitespace-only line';
            }
            if (trim($line) === '') {
                $blankRun++;
                if ($blankRun >= 3) {
                    $violations[] = $relative . ':' . ($index + 1) . ': consecutive blank lines';
                    break;
                }
            } else {
                $blankRun = 0;
            }
        }
    }

    private function collect(string $extension): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== $extension) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (in_array($relative, self::SKIP_FILES, true)) {
                continue;
            }
            $skip = false;
            foreach (self::SKIP_DIRS as $dir) {
                if (str_starts_with($relative, $dir . '/')) {
                    $skip = true;
                    break;
                }
            }
            if (!$skip) {
                $files[$relative] = $file->getPathname();
            }
        }
        ksort($files);
        return $files;
    }
}
