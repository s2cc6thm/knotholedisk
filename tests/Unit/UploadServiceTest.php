<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Api\CloudApiUploadTicket;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\UploadPolicy;
use KnotholeDisk\File\UploadService;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\User\Upload\UploadPartInput;
use KnotholeDisk\User\Upload\UploadPrecheckInput;
use KnotholeDisk\User\Upload\UploadRequestInput;
use KnotholeDisk\User\UserRecord;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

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
            $session ?? new ArraySessionStore(),
            'https://site.example/'
        );
    }

    public function testHandleRequestRejectsGuestWhenForceLoginEnabled(): void
    {
        $service = $this->makeService(['forcelogin' => 1], false, 0);
        $res = $service->handleRequest(UploadRequestInput::fromValues('pre_upload', [], []));
        $this->assertSame(-1, $res['code']);
        $this->assertSame('请先登录后上传', $res['msg']);
    }

    public function testPreUploadValidatesHashAndBlockedExtension(): void
    {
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
        $uploadId = (string) $res['upload_id'];
        $saved = $session->get('upload_sessions');
        $this->assertIsArray($saved);
        $this->assertSame('A&B "2026" \'report\'.txt', $saved[$uploadId]['name']);
    }

    public function testUploadPartValidatesSizeAndMd5BeforeWritingToStorage(): void
    {
        $stor = new FakeStorage();
        $session = new ArraySessionStore();
        $service = $this->makeService([], true, 5, null, null, $stor, $session);
        $expectedHash = md5('expected-content');

        $draft = $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'doc.txt',
            'hash' => $expectedHash,
            'size' => strlen('expected-content'),
        ]));
        $uploadId = (string) $draft['upload_id'];

        $tmpFile = tempnam(sys_get_temp_dir(), 'kd_upload_test_');
        $this->assertIsString($tmpFile);
        file_put_contents($tmpFile, 'wrong-content!!!');

        try {
            $this->expectExceptionMessage('文件MD5校验失败');
            $service->uploadPart(UploadPartInput::fromValues(['hash' => $expectedHash, 'chunk' => 1, 'upload_id' => $uploadId], ['file' => ['tmp_name' => $tmpFile]]));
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

    public function testUploadTicketConsumesOnceAndRejectsReplay(): void
    {
        $systemKey = 'test-system-key';
        $hash = str_repeat('d', 32);
        $ticket = CloudApiUploadTicket::issue([
            'uid' => 5,
            'hash' => $hash,
            'name' => 'doc.txt',
            'size' => 5,
            'ext' => 'txt',
            'chunks' => 1,
            'mode' => 'multipart',
            'nonce' => bin2hex(random_bytes(8)),
        ], $systemKey);

        $this->assertSame($hash, CloudApiUploadTicket::decode($ticket, 5, $systemKey)['hash']);
        CloudApiUploadTicket::consume($ticket);

        $replayedConsume = false;
        try {
            CloudApiUploadTicket::consume($ticket);
        } catch (CloudApiException $e) {
            $replayedConsume = $e->getMessage() === '上传票据已失效或已完成，请勿重复提交';
        }
        $this->assertTrue($replayedConsume);

        $this->expectException(CloudApiException::class);
        $this->expectExceptionMessage('上传票据已失效或已完成，请勿重复提交');
        CloudApiUploadTicket::decode($ticket, 5, $systemKey);
    }

    public function testFileRepositoryUniqueFileNameResolvesDuplicatesInBatch(): void
    {
        $db = new FakeConnection();
        $existing = ['report.txt', 'report(1).txt', 'report(2).txt'];
        $db->rows['name=:name'] = static function (string $sql, array $params) use ($existing): array|false {
            return in_array($params[':name'] ?? '', $existing, true) ? ['id' => 1] : false;
        };
        $db->allRows['kd_file WHERE uid=:uid AND lifecycle_status'] = static function () use ($existing): array {
            return array_map(static fn (string $name): array => ['name' => $name], $existing);
        };
        $repo = new FileRepository($db);

        $this->assertSame('report(3).txt', $repo->uniqueFileName(5, 0, 'report.txt'));
        $fresh = new FileRepository(new FakeConnection());
        $this->assertSame('fresh.txt', $fresh->uniqueFileName(5, 0, 'fresh.txt'));
    }

    public function testFileRepositoryEscapesLikeWildcards(): void
    {
        $db = new FakeConnection();
        $db->allRows['kd_file WHERE uid=:uid AND lifecycle_status'] = [];
        $repo = new FileRepository($db);
        $repo->searchActive(5, 0, '50%_off\\path', [], 'name', 'ASC', 0, 20);
        $calls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'getAll'));
        $this->assertNotEmpty($calls);
        $this->assertStringContainsString("ESCAPE '\\\\'", (string) $calls[0][1]);
        $this->assertSame('%50\\%\\_off\\\\path%', $calls[0][2][':kw']);
    }

    public function testFileDeliveryContentDispositionSanitizesName(): void
    {
        $response = FileDelivery::output(
            str_repeat('a', 32),
            'txt',
            5,
            "evil\";\r\nX-Injected: 1\\report.txt",
            false,
            false,
            ['storage' => 'local'],
            new FakeStorage()
        );
        $property = new \ReflectionProperty(Response::class, 'headers');
        $headers = $property->getValue($response);
        $disposition = (string) ($headers['Content-Disposition'] ?? '');

        $this->assertMatchesRegularExpression('/^attachment; filename="[ -~]+"; filename\*=UTF-8\'\'[A-Za-z0-9%._~-]+$/', $disposition);
        $this->assertSame(2, substr_count($disposition, '"'));
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
    }

    public function testFilePartMergeRejectsUnsafeHash(): void
    {
        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('文件合并失败，参数无效');
        FileDelivery::filePartMerge('../evil', 1);
    }
}
