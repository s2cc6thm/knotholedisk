<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\Input\AdminSettingsInput;
use KnotholeDisk\Admin\SettingsAdminService;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\ApiRouter;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Admin\AjaxController as AdminAjaxController;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Web\AjaxController as WebAjaxController;
use KnotholeDisk\Security\HumanVerify;
use KnotholeDisk\Security\VerifyConfig;
use KnotholeDisk\Storage\StorageFactory;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionClassConstant;
use SplFileInfo;

final class FrontendBackendContractTest extends TestCase
{
    protected function setUp(): void
    {
        StorageFactory::resetCustomDrivers();
        ApiRouter::resetCustomRoutes();
        HumanVerify::resetCustomVerifiers();
    }

    protected function tearDown(): void
    {
        StorageFactory::resetCustomDrivers();
        ApiRouter::resetCustomRoutes();
        HumanVerify::resetCustomVerifiers();
    }

    public function testStaticFrontendActionsExistInBackendActionTables(): void
    {
        $root = dirname(__DIR__, 2);
        $webActions = $this->webAjaxActions();
        $adminActions = $this->adminAjaxActions();
        $this->assertNotEmpty($webActions);
        $this->assertNotEmpty($adminActions);

        $ajaxPattern = '/ajax\.php\?act=([A-Za-z0-9_]+)/';
        $postFilePattern = '/postFileAction\(\s*[\'"]([A-Za-z0-9_]+)[\'"]/';
        $violations = [];
        $referenced = 0;
        foreach ($this->collectScripts($root) as $relative => $path) {
            $content = (string) file_get_contents($path);
            $isAdmin = preg_match('#(?:^|/)admin[-/]#', $relative) === 1;
            $table = $isAdmin ? $adminActions : $webActions;
            $label = $isAdmin ? 'admin' : 'web';
            $actions = [];
            if (preg_match_all($ajaxPattern, $content, $matches) > 0) {
                $actions = array_merge($actions, $matches[1]);
            }
            if (preg_match_all($postFilePattern, $content, $matches) > 0) {
                $actions = array_merge($actions, $matches[1]);
            }
            foreach (array_unique($actions) as $action) {
                $referenced++;
                if (!isset($table[$action])) {
                    $violations[] = $relative . ': ajax action ' . $action . ' missing from ' . $label . ' AjaxController';
                }
            }
        }

        $this->assertGreaterThan(0, $referenced);
        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function testReadOnlyActionsAreDeclaredInActionTables(): void
    {
        $webActions = $this->webAjaxActions();
        $adminActions = $this->adminAjaxActions();
        $webReadOnly = $this->privateConstant(WebAjaxController::class, 'READ_ONLY_ACTIONS');
        $adminReadOnly = $this->privateConstant(AdminAjaxController::class, 'READ_ONLY_ACTIONS');

        foreach ($webReadOnly as $action) {
            if (is_string($action)) {
                $this->assertArrayHasKey($action, $webActions);
            }
        }
        foreach ($adminReadOnly as $action) {
            if (is_string($action)) {
                $this->assertArrayHasKey($action, $adminActions);
            }
        }
    }

    public function testStorageFactoryExtensionRegistrationAndReset(): void
    {
        $receivedConfig = null;
        StorageFactory::registerDriver(
            'MinIO',
            static function (array $conf) use (&$receivedConfig): FakeStorage {
                $receivedConfig = $conf;
                return new FakeStorage();
            },
            static fn (array $conf): bool => is_string($conf['bucket'] ?? null) && $conf['bucket'] !== '',
            true,
            true
        );

        $this->assertTrue(StorageFactory::isConfigValid('minio', ['bucket' => 'demo']));
        $this->assertFalse(StorageFactory::isConfigValid('minio', ['bucket' => '']));
        $this->assertTrue(StorageFactory::isCloud(['storage' => 'minio']));
        $this->assertTrue(StorageFactory::isRangeSupported(['storage' => 'minio']));
        $driver = StorageFactory::create('minio', ['bucket' => 'demo']);
        $this->assertInstanceOf(FakeStorage::class, $driver);
        $this->assertSame(['bucket' => 'demo'], $receivedConfig);
        $this->assertNotInstanceOf(FakeStorage::class, StorageFactory::create('minio', ['bucket' => '']));

        StorageFactory::resetCustomDrivers();
        $this->assertFalse(StorageFactory::isCloud(['storage' => 'minio']));
        $this->assertFalse(StorageFactory::isConfigValid('minio', ['bucket' => 'demo']));

        $this->expectException(InvalidArgumentException::class);
        StorageFactory::registerDriver('   ', static fn (array $conf): FakeStorage => new FakeStorage());
    }

    public function testApiRouterExtensionRegistrationDispatchAndReset(): void
    {
        $baseline = ApiRouter::registeredActions();
        ApiRouter::registerRoute(
            'ext_echo',
            ['module' => 'custom', 'title' => 'Extension echo', 'public' => true, 'wrap' => 'echo'],
            static fn (ApiInput $input, ?array $user): array => [
                'user' => $user,
                'value' => $input->text('value'),
            ]
        );
        $this->assertContains('ext_echo', ApiRouter::registeredActions());

        $router = new ApiRouter(
            new FakeConnection(),
            ['api_open' => '1'],
            '127.0.0.1',
            new FakeStorage(),
            new ArraySessionStore(),
            'https://example.com/'
        );
        $this->assertSame(
            ['echo' => ['user' => null, 'value' => 'hello']],
            $router->dispatch('ext_echo', ['value' => ' hello '])
        );

        ApiRouter::resetCustomRoutes();
        $this->assertNotContains('ext_echo', ApiRouter::registeredActions());
        $this->assertSame($baseline, ApiRouter::registeredActions());

        $this->expectException(InvalidArgumentException::class);
        ApiRouter::registerRoute('', ['service' => 'system', 'method' => 'systemInfo']);
    }

    public function testHumanVerifyExtensionRegistrationAndReset(): void
    {
        $captured = [];
        HumanVerify::registerVerifier(
            'External-Risk',
            static function (mixed $payload, string $action, ?string $clientIp) use (&$captured): bool {
                $captured = [$payload, $action, $clientIp];
                return is_array($payload) && ($payload['pass'] ?? false) === true;
            },
            static fn (VerifyConfig $config): array => [
                'sitekey' => 'custom-site',
                'raw_provider' => $config->rawProvider,
            ]
        );

        $this->assertTrue(HumanVerify::hasCustomVerifier('external-risk'));
        $this->assertTrue(HumanVerify::verifyWithProvider('External-Risk', ['pass' => true], 'login', '198.51.100.7'));
        $this->assertSame([['pass' => true], 'login', '198.51.100.7'], $captured);
        $this->assertFalse(HumanVerify::verifyWithProvider('external-risk', ['pass' => false], 'login'));

        $verify = new HumanVerify(VerifyConfig::fromArray(['verify_provider' => 'external-risk']), '198.51.100.7');
        $this->assertTrue($verify->isEnabled());
        $this->assertSame([
            'enabled' => true,
            'provider' => 'external-risk',
            'sitekey' => 'custom-site',
            'raw_provider' => 'external-risk',
        ], $verify->clientConfig());
        $this->assertTrue($verify->verify(['pass' => true], 'login'));

        HumanVerify::resetCustomVerifiers();
        $this->assertFalse(HumanVerify::hasCustomVerifier('external-risk'));
        $this->assertFalse(HumanVerify::verifyWithProvider('external-risk', ['pass' => true], 'login'));
    }

    public function testSettingsAdminServiceExtendsAllowedKeysAndRejectsProtectedOverrides(): void
    {
        SettingsAdminService::registerAllowedKeys(['custom_banner_text']);
        $db = new FakeConnection();
        $service = new SettingsAdminService($db);
        $service->saveAll($this->settingsInput(['custom_banner_text' => 'hello']));

        $saved = [];
        foreach ($db->calls as $call) {
            if ($call[0] === 'exec' && str_contains((string) $call[1], 'REPLACE INTO kd_config')) {
                $saved[$call[2][':k']] = $call[2][':v'];
            }
        }
        $this->assertSame('hello', $saved['custom_banner_text'] ?? null);

        try {
            SettingsAdminService::registerAllowedKeys(['admin_pwd']);
            $this->fail('Protected keys must not be registered');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('配置键无效', $e->getMessage());
        }

        foreach (['admin_pwd', 'syskey', 'version'] as $key) {
            $protectedDb = new FakeConnection();
            $protectedService = new SettingsAdminService($protectedDb);
            try {
                $protectedService->saveAll($this->settingsInput([$key => 'override']));
                $this->fail('Protected key must be rejected: ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('系统保护配置不可通过设置表单修改', $e->getMessage());
                $this->assertCount(0, array_filter($protectedDb->calls, static fn (array $call): bool => $call[0] === 'exec'));
            }
        }
    }

    private function settingsInput(array $values): AdminSettingsInput
    {
        $request = new Request(
            'POST',
            '/admin/set.php',
            '/admin/set.php',
            '',
            [],
            $values,
            [],
            [],
            [],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://example.com/'
        );
        return AdminSettingsInput::fromRequest($request);
    }

    private function webAjaxActions(): array
    {
        $actions = [];
        foreach (['DRIVE_ACTIONS', 'FILE_ACTIONS', 'CARD_ACTIONS'] as $name) {
            foreach ($this->privateConstant(WebAjaxController::class, $name) as $action) {
                if (is_string($action) && $action !== '') {
                    $actions[$action] = true;
                }
            }
        }
        return $actions;
    }

    private function adminAjaxActions(): array
    {
        $actions = [];
        foreach ($this->privateConstant(AdminAjaxController::class, 'ACTION_GROUPS') as $action => $group) {
            if (is_string($action) && $action !== '') {
                $actions[$action] = true;
            }
        }
        return $actions;
    }

    private function privateConstant(string $class, string $name): array
    {
        $constant = (new ReflectionClass($class))->getReflectionConstant($name);
        if (!$constant instanceof ReflectionClassConstant) {
            return [];
        }
        $value = $constant->getValue();
        return is_array($value) ? $value : [];
    }

    private function collectScripts(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root . '/assets/js', RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== 'js') {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $files[$relative] = $file->getPathname();
        }
        ksort($files);
        return $files;
    }
}
