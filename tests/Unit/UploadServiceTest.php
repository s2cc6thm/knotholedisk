<?php

declare(strict_types=1);

/* UploadService 单元测试：验证鉴权、CSRF、不二次转义文件名、先验后存以及 VIP 显式豁免规则。 */

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Core\ArraySessionStore;
use RainbowDrive\File\UploadPolicy;
use RainbowDrive\File\UploadService;
use RainbowDrive\Support\Security;
use RainbowDrive\User\Upload\UploadPartInput;
use RainbowDrive\User\Upload\UploadPrecheckInput;
use RainbowDrive\User\Upload\UploadRequestInput;
use RainbowDrive\User\UserRecord;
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

    private function makeService(
        array $conf = [],
        bool $isLoggedIn = true,
        int $uid = 5,
        ?UserRecord $userRow = null,
        ?FakeConnection $db = null,
        ?FakeStorage $stor = null,
        ?ArraySessionStore $session = null
    ): UploadService {
        return new UploadService(
            $db ?? new FakeConnection(),
            $stor ?? new FakeStorage(),
            $conf,
            $uid,
            '127.0.0.1',
            $isLoggedIn,
            $userRow,
            $session ?? new ArraySessionStore()
        );
    }

    public function testHandleRequestRejectsGuestWhenForceLoginEnabled(): void
    {
        $service = $this->makeService(['forcelogin' => 1], false, 0);
        $res = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', [], []));
        $this->assertSame(-1, $res['code']);
        $this->assertSame('请先登录后上传', $res['msg']);
    }

    public function testHandleRequestEnforcesCsrfToken(): void
    {
        $service = $this->makeService();
        $res = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', ['name' => 'a.txt'], []));
        $this->assertSame(-1, $res['code']);
        $this->assertSame('CSRF TOKEN ERROR', $res['msg']);
    }

    public function testPreUploadValidatesHashAndBlockedExtension(): void
    {
        $token = Security::csrfToken();
        $_POST['csrf_token'] = $token;

        $service = $this->makeService(['type_block' => 'php|exe', 'upload_size' => 10]);
        $badHash = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', ['name' => 'demo.txt', 'hash' => 'not-a-hash', 'size' => 100], []));
        $this->assertSame('Hash格式错误', $badHash['msg']);

        $blocked = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', [
            'name' => 'shell.php',
            'hash' => str_repeat('a', 32),
            'size' => 100,
        ], []));
        $this->assertSame('不支持上传该格式文件', $blocked['msg']);

        $tooBig = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', [
            'name' => 'big.zip',
            'hash' => str_repeat('b', 32),
            'size' => 20 * 1024 * 1024,
        ], []));
        $this->assertStringContainsString('上传文件大小限制10MB', $tooBig['msg']);
    }

    public function testPreUploadStoresRawFilenameWithoutHtmlEncoding(): void
    {
        $db = new FakeConnection();
        $session = new ArraySessionStore();
        $service = $this->makeService([], true, 5, null, $db, null, $session);
        $hash = str_repeat('c', 32);

        $res = $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'A&B "2026" \'report\'.txt',
            'hash' => $hash,
            'size' => 128,
        ]));

        $this->assertSame(0, $res['code']);
        $saved = $session->get('upload_sessions');
        $this->assertIsArray($saved);
        $this->assertSame('A&B "2026" \'report\'.txt', $saved[$hash]['name']);
    }

    public function testUploadPartValidatesSizeAndMd5BeforeWritingToStorage(): void
    {
        $stor = new FakeStorage();
        $session = new ArraySessionStore();
        $service = $this->makeService([], true, 5, null, null, $stor, $session);
        $expectedHash = md5('expected-content');

        $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'doc.txt',
            'hash' => $expectedHash,
            'size' => strlen('expected-content'),
        ]));

        $tmpFile = tempnam(sys_get_temp_dir(), 'kd_upload_test_');
        $this->assertIsString($tmpFile);
        file_put_contents($tmpFile, 'wrong-content!!!');

        try {
            $this->expectExceptionMessage('文件MD5校验失败');
            $service->uploadPart(UploadPartInput::fromValues(['hash' => $expectedHash, 'chunk' => 1], ['file' => ['tmp_name' => $tmpFile]]));
        } finally {
            @unlink($tmpFile);
            $this->assertEmpty($stor->uploaded, 'Storage must not receive an orphan blob when MD5 verification fails.');
        }
    }

    public function testVipExemptionPolicyIsExplicitAndDeterministic(): void
    {
        $base = ['upload_limit' => 10, 'videoreview' => 1, 'type_block' => 'php', 'name_block' => 'bad'];

        $normal = UploadPolicy::resolveEffectiveConfig($base, true, UserRecord::fromRow(['level' => 0]));
        $this->assertSame(10, $normal['upload_limit']);
        $this->assertSame('php', $normal['type_block']);

        $vip = UploadPolicy::resolveEffectiveConfig($base, true, UserRecord::fromRow(['level' => 1]));
        $this->assertSame(0, $vip['upload_limit']);
        $this->assertSame(0, $vip['videoreview']);
        $this->assertNull($vip['type_block']);
        $this->assertNull($vip['name_block']);
    }
}
