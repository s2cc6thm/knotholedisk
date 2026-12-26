<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\App;
use KnotholeDisk\Core\Bootstrap;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\NativeSessionStore;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\Http\HttpException;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use KnotholeDisk\WebDav\WebDavException;
use KnotholeDisk\WebDav\WebDavHttp;
use KnotholeDisk\WebDav\WebDavServer;

final class ResponseLayerTest extends TestCase
{
    public function testInstallReminderStatusPageSupportsRedirect(): void
    {
        $response = StatusPage::response([
            'code' => 503,
            'badge' => '未安装',
            'title' => '系统尚未完成安装',
            'message' => '请先完成数据库配置与初始化安装后再访问站点。',
            'redirect' => '/install/',
            'redirectDelay' => 3,
            'actions' => [
                ['label' => '立即前往安装', 'href' => '/install/', 'variant' => 'primary'],
            ],
        ]);

        $this->assertSame(503, $response->status());
        $body = $response->body();
        $this->assertStringContainsString('http-equiv="refresh"', $body);
        $this->assertStringContainsString('content="3;url=/install/"', $body);
        $this->assertStringContainsString('立即前往安装', $body);
        $this->assertStringContainsString('3 秒后自动跳转', $body);
    }

    public function testFilePartMergeFailureThrowsBusinessException(): void
    {
        $hash = bin2hex(random_bytes(16));
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('分块读取失败');
        FileDelivery::filePartMerge($hash, 1);
    }

    public function testErrorHandlerStyleExceptionCanBeConvertedToResponse(): void
    {
        $exception = HttpException::notFound('未找到');
        $this->assertSame(404, $exception->status);
        $page = StatusPage::response([
            'code' => $exception->status,
            'badge' => (string) $exception->status,
            'title' => $exception->getMessage(),
            'message' => $exception->getMessage(),
        ]);
        $this->assertSame(404, $page->status());
        $this->assertStringContainsString('未找到', $page->body());
    }

    public function testWebDavFailurePathsReturnResponses(): void
    {
        try {
            WebDavHttp::parseRequestPath([
                'REQUEST_URI' => '/webdav/../secret',
                'SCRIPT_NAME' => '/webdav.php',
            ]);
            $this->fail('Expected WebDavException');
        } catch (WebDavException $e) {
            $this->assertSame(400, $e->status);
            $response = $e->toResponse();
            $this->assertSame(400, $response->status());
            $this->assertSame('Invalid path', $response->body());
        }

        try {
            WebDavHttp::destinationParts([
                'HTTP_HOST' => 'example.com',
                'SCRIPT_NAME' => '/webdav.php',
            ]);
            $this->fail('Expected WebDavException');
        } catch (WebDavException $e) {
            $this->assertSame(400, $e->status);
            $this->assertSame('', $e->toResponse()->body());
        }

        $server = new WebDavServer(new FakeConnection(), new FakeStorage(), [], '127.0.0.1');
        $options = $server->handle(['REQUEST_METHOD' => 'OPTIONS']);
        $this->assertSame(200, $options->status());
        $unauthorized = $server->handle([
            'REQUEST_METHOD' => 'PROPFIND',
            'REQUEST_URI' => '/webdav/',
            'SCRIPT_NAME' => '/webdav.php',
            'HTTP_HOST' => 'example.com',
        ]);
        $this->assertSame(401, $unauthorized->status());
        $this->assertSame('', $unauthorized->body());
    }

    public function testBootstrapInitializesStorageBeforeAdminEarlyReturn(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Core/Bootstrap.php');
        $storageInit = strpos($source, 'self::initializeStorageAndInstallLock($conf);');
        $adminReturn = strpos($source, "if (defined('IN_ADMIN')) {");
        $this->assertNotFalse($storageInit);
        $this->assertNotFalse($adminReturn);
        $this->assertLessThan($adminReturn, $storageInit);
    }

    public function testBootstrapInstallModeSkipsDatabaseAndStorage(): void
    {
        App::reset();
        $debug = false;
        try {
            Bootstrap::boot(['install' => true]);
            $debug = defined('APP_DEBUG') && APP_DEBUG;
            $this->assertTrue(App::hasRequest());
            $this->assertFalse(App::hasDb());
            $this->assertFalse(App::hasStor());
            $this->assertSame([], App::conf());
            $this->assertSame([], App::dbConfig());
            $this->assertSame(NativeSessionStore::class, App::session()::class);
        } finally {
            if (!$debug) {
                restore_error_handler();
            }
            restore_exception_handler();
            App::reset();
        }
    }
}
