<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class BootstrapBotFilterOptionTest extends TestCase
{
    private const SKIP_DIRS = [
        '.git',
        'vendor',
        'node_modules',
        'storage',
        'file',
        'private_uploads',
    ];

    private const ENTRY_FILES = [
        'ajax.php',
        'api.php',
        'cron_recycle_purge.php',
        'doc.php',
        'down.php',
        'folder.php',
        'view.php',
        'webdav.php',
        'install/index.php',
        'pay/notify.php',
        'pay/file_notify.php',
        'README.md',
    ];

    public function testLegacyOptionNameIsAbsentFromPhpSourcesAndReadme(): void
    {
        $legacy = 'tx_' . 'protect';
        $root = dirname(__DIR__, 2);
        $violations = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile()) {
                continue;
            }
            $extension = $file->getExtension();
            if ($extension !== 'php' && $file->getFilename() !== 'README.md') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            foreach (self::SKIP_DIRS as $dir) {
                if (str_starts_with($relative, $dir . '/')) {
                    continue 2;
                }
            }
            if (str_contains((string) file_get_contents($file->getPathname()), $legacy)) {
                $violations[] = $relative;
            }
        }
        $this->assertSame([], $violations);
    }

    public function testBootstrapReadsBotFilterOption(): void
    {
        $content = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Bootstrap.php');
        $this->assertStringContainsString("\$options['bot_filter']", $content);
        $this->assertStringContainsString('BotFilter::guard(false)', $content);
    }

    public function testEntriesAndReadmeUseBotFilterOption(): void
    {
        $root = dirname(__DIR__, 2);
        foreach (self::ENTRY_FILES as $relative) {
            $path = $root . '/' . $relative;
            $this->assertFileExists($path);
            $this->assertStringContainsString('bot_filter', (string) file_get_contents($path), $relative);
        }
    }
}
