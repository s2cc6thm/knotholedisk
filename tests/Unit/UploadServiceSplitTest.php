<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\File\Upload\UploadChunkService;
use KnotholeDisk\File\Upload\UploadFilePersister;
use KnotholeDisk\File\Upload\UploadPayloadValidator;
use KnotholeDisk\File\UploadPolicy;
use KnotholeDisk\File\UploadService;
use KnotholeDisk\File\UploadSession;
use KnotholeDisk\File\UploadSessionStore;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use KnotholeDisk\User\QuotaAlertService;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\User\Upload\UploadCompleteInput;
use KnotholeDisk\User\Upload\UploadPartInput;
use KnotholeDisk\User\Upload\UploadPrecheckInput;

final class UploadServiceSplitTest extends TestCase
{
    public function testPayloadValidatorNormalizesValidPrecheck(): void
    {
        $db = new FakeConnection();
        $validator = new UploadPayloadValidator($this->makePolicy($db, ['upload_size' => 10]), ['upload_size' => 10]);

        $session = $validator->validatePrecheck(UploadPrecheckInput::fromValues([
            'name' => " \x01report.txt ",
            'hash' => str_repeat('a', 32),
            'size' => 123,
            'show' => 1,
            'ispwd' => 1,
            'pwd' => 'abc123',
        ]));

        $this->assertSame('report.txt', $session->name);
        $this->assertSame(str_repeat('a', 32), $session->hash);
        $this->assertSame(123, $session->size);
        $this->assertSame('txt', $session->ext);
        $this->assertSame(0, $session->hide);
        $this->assertSame(1, $session->chunks);
        $this->assertNotNull($session->pwd);
        $this->assertNotSame('abc123', $session->pwd);
        $this->assertTrue(password_verify('abc123', $session->pwd));
    }

    public function testPayloadValidatorRejectsInvalidInputsInOriginalOrder(): void
    {
        $db = new FakeConnection();
        $conf = ['upload_size' => 10, 'type_block' => 'php|exe', 'name_block' => 'bad'];
        $validator = new UploadPayloadValidator($this->makePolicy($db, $conf), $conf);
        $hash = str_repeat('b', 32);

        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues(['name' => '', 'hash' => $hash])),
            '文件名不能为空'
        );
        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues(['name' => 'a.txt', 'hash' => 'bad-hash'])),
            'Hash格式错误'
        );
        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues([
                'name' => 'a.txt',
                'hash' => $hash,
                'ispwd' => 1,
                'pwd' => 'bad pwd!',
            ])),
            '文件密码只能为字母和数字'
        );
        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues(['name' => 'shell.php', 'hash' => $hash])),
            '不支持上传该格式文件'
        );
        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues(['name' => 'bad.txt', 'hash' => $hash])),
            '文件名包含违规字符'
        );
        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues([
                'name' => 'big.zip',
                'hash' => $hash,
                'size' => 11 * FileLimits::MEGABYTE_BYTES,
            ])),
            '上传文件大小限制10MB'
        );
    }

    public function testPayloadValidatorRequiresLoginForTargetFolder(): void
    {
        $db = new FakeConnection();
        $conf = [];
        $validator = new UploadPayloadValidator($this->makePolicy($db, $conf, 0, false), $conf);

        $this->assertBusinessError(
            fn () => $validator->validatePrecheck(UploadPrecheckInput::fromValues([
                'name' => '',
                'hash' => 'bad',
                'folder_id' => 3,
            ])),
            '请先登录后选择文件夹'
        );
    }

    public function testHashValidatorAcceptsOnly32HexChars(): void
    {
        UploadPayloadValidator::assertValidHash(str_repeat('c', 32));
        $this->assertBusinessError(
            static fn () => UploadPayloadValidator::assertValidHash('zzzz'),
            'Hash格式错误'
        );
    }

    public function testChunkServiceInitiatesSingleAndMultipleChunkSessions(): void
    {
        $store = new ArraySessionStore();
        $sessions = new UploadSessionStore(5, $store);
        $service = new UploadChunkService($sessions, new FakeStorage(), []);
        $hash = str_repeat('d', 32);

        $single = $service->initiateTransfer(
            new UploadSession('a.txt', $hash, 100, 'txt', 0, null, 0, 1),
            'a.txt'
        );
        $this->assertSame(0, $single['code']);
        $this->assertFalse($single['third']);
        $this->assertSame(1, $single['chunks']);
        $this->assertSame(FileLimits::UPLOAD_CHUNK_BYTES, $single['chunksize']);
        $this->assertSame(32, strlen((string) $single['upload_id']));
        $this->assertSame(1, $sessions->load((string) $single['upload_id'])?->chunks);

        $multiHash = str_repeat('e', 32);
        $multi = $service->initiateTransfer(
            new UploadSession('big.bin', $multiHash, FileLimits::UPLOAD_CHUNK_BYTES * 2 + 1, 'bin', 0, null, 0, 1),
            'big.bin'
        );
        $this->assertSame(3, $multi['chunks']);
        $this->assertSame(32, strlen((string) $multi['upload_id']));
        $this->assertSame(3, $sessions->load((string) $multi['upload_id'])?->chunks);
        $sessions->clear((string) $single['upload_id']);
        $sessions->clear((string) $multi['upload_id']);
    }

    public function testChunkServiceCloudDirectUploadFailureIsReported(): void
    {
        $conf = ['storage' => 'oss', 'uploadfile_type' => 1];
        $store = new ArraySessionStore();
        $service = new UploadChunkService(new UploadSessionStore(5, $store), new FakeStorage(), $conf);

        $this->assertBusinessError(
            fn () => $service->initiateTransfer(
                new UploadSession('a.txt', str_repeat('f', 32), 10, 'txt', 0, null, 0, 1),
                'a.txt'
            ),
            '获取上传参数失败，请稍后重试'
        );
    }

    public function testChunkServiceUploadPartValidatesAndUploadsFile(): void
    {
        $content = 'upload-content-' . bin2hex(random_bytes(8));
        $hash = md5($content);
        $store = new ArraySessionStore();
        $sessions = new UploadSessionStore(5, $store);
        $stor = new FakeStorage();
        $service = new UploadChunkService($sessions, $stor, []);

        $this->assertBusinessError(
            fn () => $service->uploadPart(new UploadPartInput($hash, 1, null)),
            '请选择文件'
        );
        $this->assertBusinessError(
            fn () => $service->uploadPart(UploadPartInput::fromValues(
                ['hash' => $hash, 'chunk' => 1],
                ['file' => ['tmp_name' => '/tmp/none', 'name' => 'a.txt', 'size' => 1, 'error' => 0]]
            )),
            '参数校验失败，请刷新页面重试'
        );

        $sessions->save(new UploadSession('a.txt', $hash, strlen($content), 'txt', 0, null, 0, 1));

        $wrongSize = tempnam(sys_get_temp_dir(), 'kd_chunk_');
        $this->assertIsString($wrongSize);
        file_put_contents($wrongSize, 'short');
        try {
            $this->assertBusinessError(
                fn () => $service->uploadPart(UploadPartInput::fromValues(
                    ['hash' => $hash, 'chunk' => 1],
                    ['file' => ['tmp_name' => $wrongSize, 'name' => 'a.txt', 'size' => 5, 'error' => 0]]
                )),
                '文件大小校验失败'
            );
        } finally {
            @unlink($wrongSize);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'kd_chunk_');
        $this->assertIsString($tmp);
        file_put_contents($tmp, $content);
        try {
            $result = $service->uploadPart(UploadPartInput::fromValues(
                ['hash' => $hash, 'chunk' => 1],
                ['file' => ['tmp_name' => $tmp, 'name' => 'a.txt', 'size' => strlen($content), 'error' => 0]]
            ));
            $this->assertSame(0, $result['code']);
            $this->assertTrue($result['completed']);
            $this->assertCount(1, $stor->uploaded);
            $this->assertSame($hash, $stor->uploaded[0][0]);
        } finally {
            @unlink($tmp);
            $sessions->clear($hash);
        }
    }

    public function testPersisterCreatesInstantRecordAndAdjustsQuota(): void
    {
        $db = new FakeConnection();
        $db->insertId = 301;
        $store = new ArraySessionStore();
        $persister = $this->makePersister($db, $store);
        $existing = FileRecord::fromRow([
            'id' => 88,
            'uid' => 9,
            'name' => 'old.txt',
            'type' => 'txt',
            'size' => 2048,
            'hash' => str_repeat('a', 32),
        ]);

        $result = $persister->createInstantUploadRecord(
            new UploadSession('new.txt', str_repeat('a', 32), 2048, 'txt', 1, 'hashed-pwd', 0, 1),
            'new.txt',
            $existing
        );

        $this->assertSame(1, $result['code']);
        $this->assertSame('文件上传成功！(秒传)', $result['msg']);
        $this->assertSame(301, $result['id']);
        $this->assertSame(2048, $result['size']);
        $this->assertSame('txt', $result['type']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertCount(2, $execCalls);
        $this->assertStringContainsString('INSERT INTO kd_file', (string) $execCalls[0][1]);
        $this->assertSame('hashed-pwd', $execCalls[0][2][':pwd']);
        $this->assertStringContainsString('storage_used=storage_used+:delta', (string) $execCalls[1][1]);
        $this->assertSame(2048, $execCalls[1][2][':delta']);
    }

    public function testPersisterFinalizesUploadAndClearsSession(): void
    {
        $db = new FakeConnection();
        $db->insertId = 302;
        $store = new ArraySessionStore();
        $sessions = new UploadSessionStore(5, $store);
        $persister = $this->makePersister($db, $store);
        $hash = str_repeat('f', 32);
        $sessions->save(new UploadSession('done.txt', $hash, 512, 'txt', 0, null, 0, 1));

        $result = $persister->finalizeUpload(new UploadSession('done.txt', $hash, 512, 'txt', 0, null, 0, 1));

        $this->assertSame(1, $result['code']);
        $this->assertSame('文件上传成功！', $result['msg']);
        $this->assertSame(302, $result['id']);
        $this->assertSame('done.txt', $result['name']);
        $this->assertNull($sessions->load($hash));
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('INSERT INTO kd_file', (string) $execCalls[0][1]);
        $this->assertStringContainsString('storage_used=storage_used+:delta', (string) $execCalls[1][1]);
    }

    public function testPersisterRejectsOverQuotaAndTracksGuestOwnership(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_user WHERE uid=:uid'] = [
            'uid' => 5,
            'storage_used' => 1048576,
            'u_storage_quota' => 0,
            'last_traffic_reset_time' => date('Y-m-d H:i:s'),
        ];
        $store = new ArraySessionStore();
        $persister = $this->makePersister($db, $store, ['user_storage_quota' => 1]);
        $this->assertBusinessError(
            fn () => $persister->assertUserStorageQuota(10),
            '当前用户存储空间已满，请联系管理员'
        );

        $guestDb = new FakeConnection();
        $guestDb->insertId = 303;
        $guestStore = new ArraySessionStore();
        $guestPersister = $this->makePersister($guestDb, $guestStore, [], 0, false);
        $guest = $guestPersister->createInstantUploadRecord(
            new UploadSession('guest.txt', str_repeat('a', 32), 12, 'txt', 0, null, 0, 1),
            'guest.txt',
            FileRecord::fromRow(['id' => 1, 'type' => 'txt', 'size' => 12, 'hash' => str_repeat('a', 32)])
        );
        $this->assertSame(303, $guest['id']);
        $this->assertSame([303], $guestStore->get('fileids'));
        $this->assertNotNull($guestStore->getCookie('guest_token'));
        $guestExec = array_values(array_filter($guestDb->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertCount(1, $guestExec);
    }

    public function testUploadServiceCompleteUploadRoundTrip(): void
    {
        $db = new FakeConnection();
        $store = new ArraySessionStore();
        $service = new UploadService($db, new FakeStorage(), [], 5, '127.0.0.1', true, null, $store, 'https://site.example/');
        $hash = str_repeat('a', 32);

        $draft = $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'roundtrip.txt',
            'hash' => $hash,
            'size' => 64,
        ]));
        $this->assertSame(0, $draft['code']);
        $uploadId = (string) $draft['upload_id'];
        $this->assertSame(32, strlen($uploadId));

        $done = $service->completeUpload(new UploadCompleteInput($hash, $uploadId));
        $this->assertSame(1, $done['code']);
        $this->assertSame('roundtrip.txt', $done['name']);
        $this->assertSame(101, $done['id']);
        $this->assertNull((new UploadSessionStore(5, $store))->load($uploadId));

        $this->assertBusinessError(
            fn () => $service->completeUpload(new UploadCompleteInput(str_repeat('b', 32))),
            '参数校验失败，请刷新页面重试'
        );
    }

    public function testUploadServiceKeepsSameHashTransfersIndependent(): void
    {
        $db = new FakeConnection();
        $store = new ArraySessionStore();
        $service = new UploadService($db, new FakeStorage(), [], 5, '127.0.0.1', true, null, $store, 'https://site.example/');
        $hash = str_repeat('9', 32);

        $first = $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'first.txt',
            'hash' => $hash,
            'size' => 64,
        ]));
        $second = $service->preUpload(UploadPrecheckInput::fromValues([
            'name' => 'second.txt',
            'hash' => $hash,
            'size' => 64,
        ]));
        $this->assertNotSame($first['upload_id'], $second['upload_id']);

        $doneFirst = $service->completeUpload(new UploadCompleteInput($hash, (string) $first['upload_id']));
        $doneSecond = $service->completeUpload(new UploadCompleteInput($hash, (string) $second['upload_id']));
        $this->assertSame(1, $doneFirst['code']);
        $this->assertSame(1, $doneSecond['code']);
        $this->assertNotSame($doneFirst['name'], $doneSecond['name']);
    }

    private function makePolicy(FakeConnection $db, array $conf, int $uid = 5, bool $loggedIn = true): UploadPolicy
    {
        return new UploadPolicy(
            $conf,
            $uid,
            '127.0.0.1',
            $loggedIn,
            new FileRepository($db),
            new FolderRepository($db),
            new FileWriteRepository($db),
            'https://site.example/'
        );
    }

    private function makePersister(
        FakeConnection $db,
        ArraySessionStore $store,
        array $conf = [],
        int $uid = 5,
        bool $loggedIn = true
    ): UploadFilePersister {
        $sessions = new UploadSessionStore($uid, $store);
        $files = new FileRepository($db);
        $writes = new FileWriteRepository($db);
        $policy = $this->makePolicy($db, $conf, $uid, $loggedIn);
        return new UploadFilePersister(
            $db,
            $sessions,
            $files,
            $writes,
            new QuotaService($db, $conf),
            new QuotaAlertService($db, $conf),
            $policy,
            $store,
            $uid,
            '127.0.0.1',
            SYS_KEY
        );
    }

    private function assertBusinessError(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Expected BusinessException: ' . $message);
        } catch (BusinessException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }
}
