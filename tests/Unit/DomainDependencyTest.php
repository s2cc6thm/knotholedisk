<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class DomainDependencyTest extends TestCase
{
    private const ROOT_BOUNDARIES = [
        'src/Admin/PaymentAdminService.php',
        'src/Admin/TrafficResetDiagnosticService.php',
        'src/Admin/UpdateAdminService.php',
        'src/Api/CloudApiWallet.php',
        'src/Billing/WithdrawQrService.php',
        'src/User/UserWalletService.php',
    ];

    public function testDomainAndServiceFilesDoNotReadGlobalRuntimeState(): void
    {
        $root = dirname(__DIR__, 2);
        $directories = ['File', 'User', 'Billing', 'Message', 'Api', 'Security', 'Admin'];
        $violations = [];
        foreach ($directories as $directory) {
            $path = $root . '/src/' . $directory;
            if (!is_dir($path)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
            foreach ($iterator as $file) {
                if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = 'src/' . $directory . '/' . substr($file->getPathname(), strlen($path) + 1);
                $tokens = token_get_all((string) file_get_contents($file->getPathname()));
                foreach ($tokens as $index => $token) {
                    if (!is_array($token) || $token[0] !== T_STRING) {
                        continue;
                    }
                    $name = $token[1];
                    if (in_array($name, ['APP_DEBUG', 'SYS_KEY', 'VERSION'], true) || ($name === 'ROOT' && !in_array($relative, self::ROOT_BOUNDARIES, true))) {
                        $violations[] = $relative . ':' . $token[2] . ' uses ' . $token[1];
                    }
                    if ($token[1] === 'App') {
                        $nextIndex = $index + 1;
                        while (isset($tokens[$nextIndex]) && is_array($tokens[$nextIndex]) && $tokens[$nextIndex][0] === T_WHITESPACE) {
                            $nextIndex++;
                        }
                        if (isset($tokens[$nextIndex]) && is_array($tokens[$nextIndex]) && $tokens[$nextIndex][0] === T_DOUBLE_COLON) {
                            $violations[] = $relative . ':' . $token[2] . ' uses App::';
                        }
                    }
                }
            }
        }
        $this->assertSame([], $violations, implode("\n", $violations));
    }
}
