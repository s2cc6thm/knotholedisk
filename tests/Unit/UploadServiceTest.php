<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\File\UploadService;
use RainbowDrive\Support\Security;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\Tests\Support\FakeStorage;

final class UploadServiceTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        $_SERVER = [];
    }

    private function makeService(array $conf = [], bool $isLoggedIn = true, int $uid = 5): UploadService
    {
        return new UploadService(new FakeConnection(), new FakeStorage(), $conf, $uid, '127.0.0.1', $isLoggedIn);
    }

    public function testHandleRequestRejectsGuestWhenForceLoginEnabled(): void
    {
        $service = $this->makeService(['forcelogin' => 1], false, 0);
        $res = $service->handleRequest('pre_upload', [], []);
        $this->assertSame(-1, $res['code']);
        $this->assertSame('请先登录后上传', $res['msg']);
    }

    public function testHandleRequestEnforcesCsrfToken(): void
    {
        $service = $this->makeService();
        $res = $service->handleRequest('pre_upload', ['name' => 'a.txt'], []);
        $this->assertSame(-1, $res['code']);
        $this->assertSame('CSRF TOKEN ERROR', $res['msg']);
    }

    public function testPreUploadValidatesHashAndBlockedExtension(): void
    {
        $token = Security::csrfToken();
        $_POST['csrf_token'] = $token;

        $service = $this->makeService(['type_block' => 'php|exe', 'upload_size' => 10]);
        $badHash = $service->handleRequest('pre_upload', ['name' => 'demo.txt', 'hash' => 'not-a-hash', 'size' => 100], []);
        $this->assertSame('Hash格式错误', $badHash['msg']);

        $blocked = $service->handleRequest('pre_upload', [
            'name' => 'shell.php',
            'hash' => str_repeat('a', 32),
            'size' => 100,
        ], []);
        $this->assertSame('不支持上传该格式文件', $blocked['msg']);

        $tooBig = $service->handleRequest('pre_upload', [
            'name' => 'big.zip',
            'hash' => str_repeat('b', 32),
            'size' => 20 * 1024 * 1024,
        ], []);
        $this->assertStringContainsString('上传文件大小限制10MB', $tooBig['msg']);
    }
}
