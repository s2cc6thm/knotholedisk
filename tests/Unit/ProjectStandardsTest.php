<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use SplFileInfo;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use PHPUnit\Framework\TestCase;

final class ProjectStandardsTest extends TestCase
{
    private const SKIP_DIRS = [
        '.git',
        'vendor',
        'node_modules',
        'storage',
        'file',
        'private_uploads',
        'SDK',
    ];

    private const SKIP_FILES = [
        'config.php',
        'config.example.php',
        'tests/Unit/ProjectStandardsTest.php',
    ];

    private const VENDOR_ASSETS = [
        'layer-theme.css',
        'qrcode.min.js',
        'spark-md5.min.js',
    ];

    private const PSEUDO_URL_FIXTURE_FILES = [
        'tests/Unit/StorageFactoryAndEnumsTest.php',
    ];

    private const HTTP_ADAPTER_ALLOWLIST = [
        'src/Core/Bootstrap.php',
        'src/Core/ErrorHandler.php',
        'src/Core/NativeSessionStore.php',
        'src/Core/SessionToken.php',
        'src/Http/Request.php',
        'src/File/FileDelivery.php',
        'src/Support/BotFilter.php',
        'src/Support/Http.php',
        'src/Support/Navigation.php',
        'src/Support/SitePath.php',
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
            $checkDomainSuperglobals = str_starts_with($relative, 'src/') && !in_array($relative, self::HTTP_ADAPTER_ALLOWLIST, true);
            $forbiddenSuperglobals = ['$_GET', '$_POST', '$_REQUEST', '$_COOKIE', '$_SESSION', '$_FILES', '$_SERVER'];
            foreach (token_get_all($content) as $token) {
                if (!is_array($token)) {
                    continue;
                }
                if ($token[0] === T_GLOBAL) {
                    $violations[] = $relative . ':' . $token[2] . ': global keyword is forbidden';
                    break;
                }
                if ($checkDomainSuperglobals && $token[0] === T_VARIABLE && in_array($token[1], $forbiddenSuperglobals, true)) {
                    $violations[] = $relative . ':' . $token[2] . ': domain layer must not access ' . $token[1] . ' directly';
                    break;
                }
            }
            if (str_contains($content, '$GLOBALS[')) {
                $violations[] = $relative . ': $GLOBALS access is forbidden';
            }
            if (str_starts_with($relative, 'src/') && (str_contains($content, 'throw new Exception') || str_contains($content, 'throw new \\Exception'))) {
                $violations[] = $relative . ': generic Exception is forbidden; use BusinessException or a domain exception';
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
            if (
                !in_array($relative, self::PSEUDO_URL_FIXTURE_FILES, true)
                && preg_match('/href\s*=\s*["\']\s*javascript:/i', $content) === 1
            ) {
                $violations[] = $relative . ': javascript: pseudo-URL is forbidden';
            }
            if (preg_match_all('/View::(?:render|page|admin)\(\s*[\'"]([a-zA-Z0-9_\/\-]+)[\'"]\s*(?:,|\))/', $content, $matches) > 0) {
                foreach ($matches[1] as $tpl) {
                    $tplFile = $root . '/templates/' . $tpl . '.php';
                    if (!is_file($tplFile)) {
                        $violations[] = $relative . ': missing template ' . $tpl;
                    }
                }
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }
        foreach (glob($root . '/*.html') ?: [] as $htmlPath) {
            if (preg_match('/href\s*=\s*["\']\s*javascript:/i', (string) file_get_contents($htmlPath)) === 1) {
                $violations[] = basename($htmlPath) . ': javascript: pseudo-URL is forbidden';
            }
        }
        $this->assertSame([], array_slice($violations, 0, 50), implode("\n", array_slice($violations, 0, 50)));
    }

    public function testCsrfIsCentralizedInGuard(): void
    {
        $root = dirname(__DIR__, 2);
        foreach ($this->collect('php') as $relative => $path) {
            if (str_starts_with($relative, 'src/Http/')) {
                $content = (string) file_get_contents($path);
                $this->assertDoesNotMatchRegularExpression('/Security::csrf(?:Token|Verify)\s*\(|hash_equals\s*\(\s*\$csrf\b/', $content, $relative);
            }
            if (str_starts_with($relative, 'src/')) {
                $content = (string) file_get_contents($path);
                $this->assertDoesNotMatchRegularExpression('/Security::csrf(?:Token|Verify)\s*\(|postString\s*\(\s*[\'\"]csrf[\'\"]/', $content, $relative);
            }
        }
        $security = (string) file_get_contents($root . '/src/Support/Security.php');
        $this->assertStringNotContainsString('csrfToken', $security);
        $this->assertStringNotContainsString('csrfVerify', $security);
    }

    public function testSrcFilesDoNotExitEchoOrWriteHeadersDirectly(): void
    {
        $outputAdapters = [
            'src/Core/Bootstrap.php',
            'src/Core/NativeSessionStore.php',
            'src/Core/SessionToken.php',
            'src/Http/Response.php',
        ];
        $violations = [];
        foreach ($this->collect('php') as $relative => $path) {
            if (!str_starts_with($relative, 'src/')) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if (str_contains($content, 'StatusPage::render')) {
                $violations[] = $relative . ': StatusPage::render is forbidden';
            }
            if (in_array($relative, $outputAdapters, true) || str_starts_with($relative, 'src/Storage/Driver/')) {
                continue;
            }
            $tokens = [];
            foreach (token_get_all($content) as $token) {
                if (is_array($token)) {
                    if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $tokens[] = $token;
                } else {
                    $tokens[] = $token;
                }
            }
            $count = count($tokens);
            for ($index = 0; $index < $count; $index++) {
                $token = $tokens[$index];
                if (!is_array($token)) {
                    continue;
                }
                $line = $token[2];
                if (in_array($token[0], [T_EXIT, T_ECHO, T_PRINT, T_OPEN_TAG_WITH_ECHO], true)) {
                    $violations[] = $relative . ':' . $line . ': direct output or exit is forbidden';
                    continue;
                }
                if ($token[0] !== T_STRING || !in_array(strtolower($token[1]), ['header', 'http_response_code', 'setcookie'], true)) {
                    continue;
                }
                $next = $tokens[$index + 1] ?? null;
                $previous = $tokens[$index - 1] ?? null;
                if ($next !== '(') {
                    continue;
                }
                if (is_array($previous) && in_array($previous[0], [T_FUNCTION, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                    continue;
                }
                $violations[] = $relative . ':' . $line . ': direct header output is forbidden';
            }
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
            if (preg_match('/<style[\s>]/i', $content) === 1) {
                $violations[] = $relative . ': inline <style> block inside JS is forbidden';
            }
            if (preg_match('/\bon(click|dblclick|contextmenu|change|input|submit)\s*=\s*["\']/', $content) === 1) {
                $violations[] = $relative . ': dynamic inline DOM event handler in JS string is forbidden';
            }
            if (preg_match('/href\s*=\s*["\']\s*javascript:/i', $content) === 1) {
                $violations[] = $relative . ': javascript: pseudo-URL is forbidden';
            }
            if (preg_match('/\sstyle\s*=\s*["\']/i', $content) === 1) {
                $violations[] = $relative . ': inline style attribute concatenation in JS is forbidden';
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }

        foreach ($this->collect('css') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            if (preg_match('/(?:^|\/)part-\d+\.css$/', $relative) === 1) {
                $violations[] = $relative . ': mechanical part-XX.css split is forbidden';
            }
            $content = (string) file_get_contents($path);
            $lines = explode("\n", $content);
            if (preg_match_all('/@import\s+url\([\'"]?([^\'")]+)[\'"]?\)/i', $content, $matches) > 0) {
                foreach ($matches[1] as $importRel) {
                    if (str_starts_with($importRel, 'http://') || str_starts_with($importRel, 'https://')) {
                        continue;
                    }
                    $resolved = dirname($path) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $importRel);
                    if (!is_file($resolved)) {
                        $violations[] = $relative . ': broken @import ' . $importRel;
                    } elseif (preg_match('/@import\s+url\(/i', (string) file_get_contents($resolved)) === 1) {
                        $violations[] = $relative . ': nested two-level @import via ' . $importRel;
                    }
                }
            }
            $this->assertCleanWhitespace($relative, $lines, $violations);
        }
        $this->assertSame([], array_slice($violations, 0, 50), implode("\n", array_slice($violations, 0, 50)));
    }

    public function testOwnCodeContainsNoComments(): void
    {
        $violations = [];
        foreach ($this->collect('php') as $relative => $path) {
            foreach (token_get_all((string) file_get_contents($path)) as $token) {
                if (!is_array($token)) {
                    continue;
                }
                if ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT) {
                    $violations[] = $relative . ':' . $token[2] . ': comments are forbidden';
                    break;
                }
            }
        }
        foreach ($this->collect('css') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            if (str_contains((string) file_get_contents($path), '/*')) {
                $violations[] = $relative . ': CSS comments are forbidden';
            }
        }
        $this->assertSame([], array_slice($violations, 0, 50), implode("\n", array_slice($violations, 0, 50)));
    }

    public function testLegacyDirectoriesFilesAndIdentifiersAreAbsent(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (['includes', 'tour', 'docs'] as $directory) {
            $this->assertDirectoryDoesNotExist($root . '/' . $directory, $directory . ' must remain removed');
        }
        foreach (['index.html', 'redeem.php', 'admin/file-view.php', 'admin/traffic_reset_diagnostic.php'] as $file) {
            $this->assertFileDoesNotExist($root . '/' . $file, $file . ' must remain removed');
        }
        $legacyTokens = ['RainbowDrive', '!@#%!s!0', 'gonggao', 'gg_file', 'tongji', 'tour_notice'];
        $violations = [];
        foreach ($this->collect('php') as $relative => $path) {
            $content = (string) file_get_contents($path);
            foreach ($legacyTokens as $token) {
                if (str_contains($content, $token)) {
                    $violations[] = $relative . ': legacy identifier ' . $token;
                }
            }
        }
        $this->assertSame([], $violations);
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
