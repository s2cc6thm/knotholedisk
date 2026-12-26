<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AssetIntegrityTest extends TestCase
{
    private const VENDOR_ASSETS = [
        'layer-theme.css',
        'qrcode.min.js',
        'spark-md5.min.js',
    ];

    public function testCssHasNoImportChainsOrLegacyFragments(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        foreach ($this->collect($root, 'css') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if (str_contains($content, '@import')) {
                $violations[] = $relative . ': @import is forbidden; link module files directly';
            }
            if (preg_match('/^(legacy|responsive-legacy)\.css$/', basename($path)) === 1) {
                $violations[] = $relative . ': legacy stylesheet name is forbidden';
            }
            if (!is_file($path) || trim($content) === '') {
                $violations[] = $relative . ': empty stylesheet';
            }
        }
        $this->assertSame([], $violations);
        $this->assertFileDoesNotExist($root . '/assets/css/user-pages');
        $this->assertFileDoesNotExist($root . '/assets/css/ol-ui/legacy.css');
        $this->assertFileDoesNotExist($root . '/assets/css/disk/responsive-legacy.css');
    }

    public function testOwnAssetsContainNoDuplicateContent(): void
    {
        $root = dirname(__DIR__, 2);
        $hashes = [];
        $violations = [];
        foreach (['css', 'js'] as $extension) {
            foreach ($this->collect($root, $extension) as $relative => $path) {
                if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                    continue;
                }
                $hash = md5((string) file_get_contents($path));
                if (isset($hashes[$hash])) {
                    $violations[] = $relative . ' duplicates ' . $hashes[$hash];
                } else {
                    $hashes[$hash] = $relative;
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testEveryPageAssetReferenceExists(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        $phpFiles = [];
        foreach (['src/Http', 'templates'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $phpFiles[] = $file->getPathname();
                }
            }
        }
        foreach ($phpFiles as $path) {
            $content = (string) file_get_contents($path);
            if (preg_match_all('/[\'"]([A-Za-z0-9_\/.\-]+\.(?:css|js))[\'"]/', $content, $matches) === 0) {
                continue;
            }
            foreach ($matches[1] as $asset) {
                if (str_starts_with($asset, 'css/')) {
                    $asset = substr($asset, 4);
                }
                if (str_starts_with($asset, 'js/')) {
                    $asset = substr($asset, 3);
                }
                $extension = pathinfo($asset, PATHINFO_EXTENSION);
                if (!in_array($extension, ['css', 'js'], true)) {
                    continue;
                }
                $candidate = $root . '/assets/' . ($extension === 'css' ? 'css/' : 'js/') . $asset;
                if (!is_file($candidate)) {
                    $base = basename($asset);
                    if (in_array($base, self::VENDOR_ASSETS, true)) {
                        continue;
                    }
                    if (in_array($base, ['admin.css', 'style.css', 'ol-ui.css', 'codebase-theme.css', 'user_center.css', 'message-utils.js'], true)) {
                        $missing[] = str_replace($root . '/', '', $path) . ' -> removed asset ' . $asset;
                        continue;
                    }
                    if (str_starts_with($asset, 'pages/') || str_contains($asset, '/')) {
                        $missing[] = str_replace($root . '/', '', $path) . ' -> ' . $asset;
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)));
    }

    public function testTemplatesContainNoInlineEventHandlers(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        $pattern = '/\son(?:abort|blur|cancel|change|click|close|contextmenu|copy|cut|dblclick|drag|dragend|dragenter|dragleave|dragover|dragstart|drop|error|focus|focusin|focusout|input|invalid|keydown|keypress|keyup|load|mousedown|mouseenter|mouseleave|mousemove|mouseout|mouseover|mouseup|paste|reset|resize|scroll|select|submit|touchcancel|touchend|touchmove|touchstart|wheel)\s*=\s*["\']/i';
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/templates', \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as $match) {
                    $line = substr_count(substr($content, 0, (int) $match[1]), "\n") + 1;
                    $violations[] = $relative . ':' . $line . ': inline event handler ' . trim($match[0]);
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testOwnJavaScriptAvoidsWindowFunctionExports(): void
    {
        $root = dirname(__DIR__, 2);
        $allowed = ['KD', 'MessageUtils', 'fetch'];
        $patterns = [
            '/window\.([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(?:async\s+)?function\b/',
            '/window\.([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(?:async\s*)?\([^)]*\)\s*=>/',
            '/window\.([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(?:async\s+)?[A-Za-z_$][A-Za-z0-9_$]*\s*;/',
            '/window\.([A-Za-z_$][A-Za-z0-9_$]*)\s*=\s*(?:async\s+)?class\b/',
        ];
        $violations = [];
        foreach ($this->collect($root, 'js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches) > 0) {
                    foreach ($matches[1] as $name) {
                        if (!in_array($name, $allowed, true)) {
                            $violations[] = $relative . ': window.' . $name . ' function export is forbidden';
                        }
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($violations)));
    }

    public function testOwnJavaScriptAvoidsUnsafeHtmlConcatenation(): void
    {
        $root = dirname(__DIR__, 2);
        $patterns = [
            '/["\'][^"\'\n]*<[^"\'\n]*["\']\s*\+\s*(?:data|res|json|item|row|response|msg)\.[A-Za-z_$][A-Za-z0-9_$]*(?:\.[A-Za-z_$][A-Za-z0-9_$]*)*\s*\+\s*["\']/',
            '/(?:data|res|json|item|row|response|msg)\.[A-Za-z_$][A-Za-z0-9_$]*(?:\.[A-Za-z_$][A-Za-z0-9_$]*)*\s*\+\s*["\'][^"\'\n]*</',
            '/`[^`\n]*<[^`\n]*\$\{\s*(?:data|res|json|item|row|response|msg)\./',
        ];
        $violations = [];
        foreach ($this->collect($root, 'js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if (preg_match('/\bdocument\.write\s*\(|\binsertAdjacentHTML\s*\(/', $content) === 1) {
                $violations[] = $relative . ': direct HTML document writing is forbidden';
            }
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content, $matches) === 1) {
                    $violations[] = $relative . ': unescaped HTML concatenation -> ' . $matches[0];
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testPageScriptsReferencedByControllersExist(): void
    {
        $root = dirname(__DIR__, 2);
        $scripts = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/src/Http', \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $arrays = [];
            if (preg_match_all('/[\'"]pageJs[\'"]\s*=>\s*\[(.*?)\]/s', $content, $matches) > 0) {
                $arrays = array_merge($arrays, $matches[1]);
            }
            if (preg_match_all('/\$pageJs\s*=\s*\[(.*?)\]/s', $content, $matches) > 0) {
                $arrays = array_merge($arrays, $matches[1]);
            }
            foreach ($arrays as $body) {
                if (preg_match_all('/[\'"]([A-Za-z0-9_\/.\-]+\.js)[\'"]/', $body, $matches) > 0) {
                    foreach ($matches[1] as $script) {
                        $scripts[$script][] = $relative;
                    }
                }
            }
            if (preg_match_all('/\$pageJs\[\]\s*=\s*[\'"]([A-Za-z0-9_\/.\-]+\.js)[\'"]/', $content, $matches) > 0) {
                foreach ($matches[1] as $script) {
                    $scripts[$script][] = $relative;
                }
            }
        }
        $missing = [];
        foreach ($scripts as $script => $owners) {
            if (!is_file($root . '/assets/js/' . $script)) {
                $missing[] = implode(', ', array_unique($owners)) . ' -> assets/js/' . $script;
            }
        }
        $this->assertSame([], $missing);
    }

    public function testOwnJavaScriptDoesNotRedefineSharedHelpers(): void
    {
        $root = dirname(__DIR__, 2);
        $helpers = ['escapeHtml', 'escapeAttr', 'createEl', 'clearNode'];
        $violations = [];
        foreach ($this->collect($root, 'js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true) || $relative === 'assets/js/csrf-setup.js') {
                continue;
            }
            $content = (string) file_get_contents($path);
            foreach ($helpers as $helper) {
                $pattern = '/(?:function\s+' . $helper . '\s*\(|(?:const|let|var)\s+' . $helper . '\s*=\s*(?:function\b|\())/';
                if (preg_match($pattern, $content) === 1) {
                    $violations[] = $relative . ': duplicate ' . $helper . ' definition; reuse window.KD';
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testOwnJavaScriptContainsNoInlineEventHandlers(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        $pattern = '/\son(?:abort|blur|cancel|change|click|close|contextmenu|copy|cut|dblclick|drag|dragend|dragenter|dragleave|dragover|dragstart|drop|error|focus|focusin|focusout|input|invalid|keydown|keypress|keyup|load|mousedown|mouseenter|mouseleave|mousemove|mouseout|mouseover|mouseup|paste|reset|resize|scroll|select|submit|touchcancel|touchend|touchmove|touchstart|wheel)\s*=\s*["\']/i';
        foreach ($this->collect($root, 'js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            if (preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as $match) {
                    $line = substr_count(substr($content, 0, (int) $match[1]), "\n") + 1;
                    $violations[] = $relative . ':' . $line . ': inline event handler ' . trim($match[0]);
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testOwnJavaScriptAvoidsUnsafeInnerHtmlAssignment(): void
    {
        $root = dirname(__DIR__, 2);
        $patterns = [
            '/\.innerHTML\s*=\s*[^;\n]*\+\s*(?:data|res|json|item|row|response|msg)\.[A-Za-z_$][A-Za-z0-9_$]*/',
            '/\.innerHTML\s*=\s*`[^`\n]*\$\{\s*(?:data|res|json|item|row|response|msg)\./',
        ];
        $violations = [];
        foreach ($this->collect($root, 'js') as $relative => $path) {
            if (in_array(basename($path), self::VENDOR_ASSETS, true)) {
                continue;
            }
            $content = (string) file_get_contents($path);
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content, $matches) === 1) {
                    $violations[] = $relative . ': unescaped innerHTML concatenation -> ' . $matches[0];
                }
            }
        }
        $this->assertSame([], $violations);
    }

    public function testPageScriptsListsContainNoDuplicates(): void
    {
        $root = dirname(__DIR__, 2);
        $violations = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/src/Http', \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $arrays = [];
            if (preg_match_all('/[\'"]pageJs[\'"]\s*=>\s*\[(.*?)\]/s', $content, $matches) > 0) {
                $arrays = array_merge($arrays, $matches[1]);
            }
            if (preg_match_all('/\$pageJs\s*=\s*\[(.*?)\]/s', $content, $matches) > 0) {
                $arrays = array_merge($arrays, $matches[1]);
            }
            foreach ($arrays as $body) {
                if (preg_match_all('/[\'"]([A-Za-z0-9_\/.\-]+\.js)[\'"]/', $body, $matches) > 0) {
                    $seen = [];
                    foreach ($matches[1] as $script) {
                        if (isset($seen[$script])) {
                            $violations[] = $relative . ' -> duplicate page script ' . $script;
                        }
                        $seen[$script] = true;
                    }
                }
            }
        }
        $this->assertSame([], array_values(array_unique($violations)));
    }

    public function testSharedMessageAndUploadModulesLoadInOrder(): void
    {
        $root = dirname(__DIR__, 2);
        $expectations = [
            'src/Http/User/InboxController.php' => ['page-data.js', 'verify.js', 'messages/utils.js', 'messages/api.js', 'messages/render.js', 'messages/compose.js', 'messages/app.js', 'messages/inbox.js'],
            'src/Http/Admin/MessagesController.php' => ['messages/utils.js', 'messages/api.js', 'messages/render.js', 'messages/app.js', 'admin/messages.js'],
            'src/Http/Web/UploadController.php' => ['spark-md5.min.js', 'uploader.js', 'upload.js'],
        ];
        $violations = [];
        foreach ($expectations as $file => $expected) {
            $content = (string) file_get_contents($root . '/' . $file);
            if (preg_match('/[\'"]pageJs[\'"]\s*=>\s*\[(.*?)\]/s', $content, $matches) !== 1) {
                $violations[] = $file . ': missing pageJs list';
                continue;
            }
            $position = -1;
            foreach ($expected as $script) {
                $index = strpos($matches[1], "'" . $script . "'");
                if ($index === false) {
                    $index = strpos($matches[1], '"' . $script . '"');
                }
                if ($index === false) {
                    $violations[] = $file . ': missing module ' . $script;
                    continue;
                }
                if ($index <= $position) {
                    $violations[] = $file . ': module out of order ' . $script;
                }
                $position = $index;
            }
            foreach (['upload_page.js', 'upload-page-config.js'] as $removed) {
                if (str_contains($matches[1], $removed)) {
                    $violations[] = $file . ': removed module still referenced ' . $removed;
                }
            }
        }
        $this->assertSame([], $violations);
        $this->assertFileDoesNotExist($root . '/assets/js/upload_page.js');
        $this->assertFileDoesNotExist($root . '/assets/js/upload-page-config.js');
    }

    public function testRemovedOrphanAndEmptyShellScriptsAreAbsent(): void
    {
        $root = dirname(__DIR__, 2);
        $removed = [
            'assets/js/ckplayer.min.js',
            'assets/css/ckplayer.css',
            'assets/css/bootstrap-table.css',
            'assets/css/ol-ui',
            'assets/css/base',
            'assets/css/theme',
            'assets/css/admin-pages',
            'assets/css/pages',
            'assets/js/admin-pages',
            'assets/js/admin-messages',
            'assets/js/pages',
            'assets/js/inbox',
            'assets/js/user',
            'assets/js/verify',
            'assets/js/upload',
            'assets/js/cb-select.js',
            'assets/js/batch_upload.js',
            'assets/js/inbox/list.js',
            'assets/js/inbox/thread.js',
            'assets/js/inbox/compose.js',
            'assets/js/admin-messages/list.js',
            'assets/js/admin-messages/thread.js',
            'assets/js/admin-messages/compose.js',
        ];
        foreach ($removed as $relative) {
            $this->assertFileDoesNotExist($root . '/' . $relative, $relative . ' must remain removed');
        }
    }

    public function testEntryFilesOnlyDelegateToControllers(): void
    {
        $root = dirname(__DIR__, 2);
        $entries = [];
        foreach (['*.php', 'admin/*.php', 'user/*.php', 'pay/*.php', 'tour/*.php', 'install/index.php', 'install/update.php'] as $pattern) {
            foreach (glob($root . '/' . $pattern) ?: [] as $file) {
                $name = basename($file);
                if (in_array($name, ['bootstrap.php', 'config.php', 'config.example.php'], true)) {
                    continue;
                }
                $entries[] = $file;
            }
        }
        $allowedPatterns = [
            '/^<\?php$/',
            '/^declare\(strict_types=1\);$/',
            '/^$/',
            '/^define\(\'IN_ADMIN\', true\);$/',
            '/^\$isCli = PHP_SAPI === \'cli\';$/',
            '/^\$bootOptions = \[.*\];$/',
            '/^require .*bootstrap\.php\';$/',
            '/^\$command = new \\\\KnotholeDisk\\\\Install\\\\UpgradeCommand\(ROOT, \\\\KnotholeDisk\\\\Core\\\\Bootstrap::loadDbConfig\(\)\);$/',
            '/^if \(PHP_SAPI !== \'cli\'\) \{$/',
            '/^    http_response_code\(404\);$/',
            '/^    exit\(1\);$/',
            '/^\}$/',
            '/^exit\(\$command->run\(\)\);$/',
            '/^\\\\KnotholeDisk\\\\Http\\\\[A-Za-z\\\\]+Controller::run\(\);$/',
        ];
        $this->assertNotEmpty($entries);
        foreach ($entries as $file) {
            $relative = str_replace('\\', '/', substr($file, strlen($root) + 1));
            $lines = explode("\n", (string) file_get_contents($file));
            foreach ($lines as $index => $line) {
                $line = rtrim($line);
                if ($line === '') {
                    continue;
                }
                $matched = false;
                foreach ($allowedPatterns as $pattern) {
                    if (preg_match($pattern, $line) === 1) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    $this->fail($relative . ':' . ($index + 1) . ' unexpected entry statement: ' . $line);
                }
            }
        }
    }

    private function collect(string $root, string $extension): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root . '/assets/' . $extension, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || !$file->isFile() || $file->getExtension() !== $extension) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $files[$relative] = $file->getPathname();
        }
        ksort($files);
        return $files;
    }
}
