<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use KnotholeDisk\File\FileRecord;
use KnotholeDisk\Message\MessageFormatter;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Api\DriveContext;
use KnotholeDisk\Api\DriveNameValidator;
use KnotholeDisk\Api\DriveServiceFactory;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Message\MessageService;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use KnotholeDisk\WebDav\WebDavAccountRepository;
use KnotholeDisk\WebDav\WebDavAccountService;
use KnotholeDisk\WebDav\WebDavXml;

final class DriveApiServiceTest extends TestCase
{
    private function fakeDb(): FakeConnection
    {
        return new FakeConnection();
    }

    private function makeContext(FakeConnection $db, int $uid = 7, array $conf = []): DriveContext
    {
        $_SERVER['HTTP_HOST'] = 'drive.example.com';
        return new DriveContext($db, new FakeStorage(), $uid, $conf, null, '127.0.0.1', 'https://site.example/', new ArraySessionStore());
    }

    private function paidFileRow(array $overrides = []): array
    {
        return array_merge([
            'id' => 61,
            'uid' => 9,
            'name' => 'paid.pdf',
            'type' => 'pdf',
            'size' => 100,
            'hash' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
            'folder_id' => 50,
            'hide' => 1,
            'block' => 0,
            'pay_enabled' => 1,
            'pay_price' => 9.9,
            'direct_share_enabled' => 1,
            'normal_share_enabled' => 1,
            'share_key' => 'sharekey00000001',
            'lifecycle_status' => 'active',
        ], $overrides);
    }

    public function testTransferPreviewMarksUnpaidPaidFile(): void
    {
        $db = $this->fakeDb();
        $db->rows['hash=:hash'] = $this->paidFileRow();
        $services = new DriveServiceFactory($this->makeContext($db, 7));
        $preview = $services->transfer()->transferPreview(ApiInput::fromArray([
            'url' => 'https://site.example/file.php?hash=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
        ]));
        $this->assertTrue($preview['pay_required']);
        $this->assertFalse($preview['need_password']);
    }

    public function testTransferRejectsUnpaidPaidFileForNonOwner(): void
    {
        $db = $this->fakeDb();
        $db->rows['hash=:hash'] = $this->paidFileRow();
        $services = new DriveServiceFactory($this->makeContext($db, 7));
        try {
            $services->transfer()->transfer(ApiInput::fromArray([
                'url' => 'https://site.example/file.php?hash=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
                'password' => '',
                'target_folder_id' => 0,
            ]));
            $this->fail('未购买付费文件转存应被拒绝');
        } catch (CloudApiException $exception) {
            $this->assertSame('付费文件不支持未购转存，请先购买解锁', $exception->getMessage());
        }
        $inserted = array_values(array_filter(
            $db->calls,
            static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO kd_file')
        ));
        $this->assertSame([], $inserted);
    }

    public function testFolderTransferSkipsBlockedAndUnpaidPaidFiles(): void
    {
        $db = $this->fakeDb();
        $folderRow = [
            'folder_id' => 50,
            'uid' => 9,
            'parent_id' => 0,
            'name' => 'Shared',
            'sort' => 0,
            'share_key' => 'folderkey0000001',
            'share_need_pwd' => 0,
            'share_pwd' => '',
            'share_notice' => '',
        ];
        $db->rows['share_key=:key'] = $folderRow;
        $db->rows['folder_id=:id AND uid=:uid'] = $folderRow;
        $db->rows['SELECT * FROM kd_user WHERE uid=:uid LIMIT 1'] = [
            'uid' => 7,
            'storage_used' => 0,
            'traffic_used' => 0,
        ];
        $db->allRows['folder_id=:fid ORDER BY'] = [
            $this->paidFileRow([
                'id' => 71,
                'name' => 'free.txt',
                'hash' => 'b' . str_repeat('a', 31),
                'pay_enabled' => 0,
                'pay_price' => 0,
                'hide' => 0,
                'direct_share_enabled' => 0,
            ]),
            $this->paidFileRow([
                'id' => 72,
                'name' => 'locked-paid.txt',
                'hash' => 'c' . str_repeat('a', 31),
                'pay_enabled' => 1,
                'pay_price' => 5,
                'hide' => 1,
                'direct_share_enabled' => 0,
            ]),
            $this->paidFileRow([
                'id' => 73,
                'name' => 'blocked.txt',
                'hash' => 'd' . str_repeat('a', 31),
                'block' => 1,
                'pay_enabled' => 0,
                'pay_price' => 0,
                'hide' => 0,
                'direct_share_enabled' => 0,
            ]),
        ];
        $services = new DriveServiceFactory($this->makeContext($db, 7));
        $result = $services->transfer()->transfer(ApiInput::fromArray([
            'url' => 'https://site.example/folder.php?key=folderkey0000001',
            'password' => '',
            'target_folder_id' => 0,
        ]));
        $this->assertSame(1, $result['files']);
        $this->assertSame(2, $result['skipped']);
        $inserted = array_values(array_filter(
            $db->calls,
            static fn (array $call): bool => $call[0] === 'exec' && str_contains((string) $call[1], 'INSERT INTO kd_file')
        ));
        $this->assertCount(1, $inserted);
        $this->assertSame('free.txt', $inserted[0][2][':name']);
    }

    public function testValidateNameRejectsEmptyAndIllegalCharacters(): void
    {
        $_SERVER['HTTP_HOST'] = 'example.com';
        $context = $this->makeContext(new FakeConnection());
        $this->assertSame('report.pdf', DriveNameValidator::validate('  report.pdf  '));
        $this->expectException(CloudApiException::class);
        DriveNameValidator::validate('bad/name.txt');
    }

    public function testFormatFileBuildsExpectedShareAndDirectUrls(): void
    {
        $_SERVER['HTTP_HOST'] = 'drive.example.com';
        $context = $this->makeContext(new FakeConnection(), 7, ['type_image' => 'png|jpg']);
        $formatted = $context->formatter->formatFile(FileRecord::fromRow([
            'id' => 42,
            'name' => 'demo.png',
            'type' => 'png',
            'size' => 2048,
            'hash' => '0123456789abcdef0123456789abcdef',
            'folder_id' => 3,
            'share_key' => 'abc1234567890def',
            'direct_share_enabled' => 1,
            'normal_share_enabled' => 1,
            'share_expires_at' => date('Y-m-d H:i:s', time() + 3600),
            'pwd' => 'secret',
        ]));
        $this->assertSame(42, $formatted['file_id']);
        $this->assertTrue($formatted['has_password']);
        $this->assertFalse($formatted['share_expired']);
        $this->assertStringContainsString('share.php?key=abc1234567890def', (string) $formatted['share_link']);
        $this->assertStringContainsString('file.php?hash=0123456789abcdef0123456789abcdef', (string) $formatted['direct_link']);
        $this->assertStringContainsString('view.php?hash=0123456789abcdef0123456789abcdef.png', (string) $formatted['view_url']);
    }

    public function testRecyclePurgeDeletesSoftDeletedFile(): void
    {
        $db = $this->fakeDb();
        $db->rows["lifecycle_status='deleted'"] = [
            'id' => 88,
            'uid' => 7,
            'hash' => 'abcdef0123456789abcdef0123456789',
            'size' => 1024,
            'lifecycle_status' => 'deleted',
        ];
        $services = new DriveServiceFactory($this->makeContext($db));
        $result = $services->recycle()->recyclePurge(ApiInput::fromArray(['file_id' => 88]));
        $this->assertTrue($result['purged']);
        $this->assertSame(88, $result['file_id']);
        $this->assertSame('exec', $db->calls[1][0]);
        $this->assertStringContainsString('DELETE FROM kd_file', $db->calls[1][1]);
    }

    public function testFileDeleteDelegatesToLifecycleService(): void
    {
        $db = $this->fakeDb();
        $db->rows["lifecycle_status='active'"] = [
            'id' => 55,
            'uid' => 7,
            'size' => 50,
            'hash' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
            'block' => 0,
            'name' => 'a.txt',
            'type' => 'txt',
            'folder_id' => 0,
        ];
        $services = new DriveServiceFactory($this->makeContext($db));
        $result = $services->files()->fileDelete(ApiInput::fromArray(['file_id' => 55]));
        $this->assertSame('deleted', $result['lifecycle_status']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertStringContainsString("lifecycle_status='deleted'", $execCalls[0][1]);
        $this->assertSame('file.deleted', $execCalls[2][2][':action']);
    }

    public function testFileGetPasswordReturnsEncryptedStateOnly(): void
    {
        $db = $this->fakeDb();
        $db->rows['id=:id AND uid=:uid'] = $this->paidFileRow([
            'id' => 81,
            'uid' => 7,
            'pwd' => password_hash('secret-123', PASSWORD_DEFAULT),
            'lifecycle_status' => 'active',
        ]);
        $services = new DriveServiceFactory($this->makeContext($db, 7));
        $result = $services->files()->fileGetPassword(ApiInput::fromArray(['file_id' => 81]));
        $this->assertSame(['file_id' => 81, 'has_password' => true], $result);

        $db->rows['id=:id AND uid=:uid'] = $this->paidFileRow([
            'id' => 82,
            'uid' => 7,
            'pwd' => '',
            'lifecycle_status' => 'active',
        ]);
        $empty = $services->files()->fileGetPassword(ApiInput::fromArray(['file_id' => 82]));
        $this->assertSame(['file_id' => 82, 'has_password' => false], $empty);
    }

    public function testWebDavAccountServiceCreateRotateToggleDelete(): void
    {
        $db = $this->fakeDb();
        $service = new WebDavAccountService(new WebDavAccountRepository($db), new FolderRepository($db), 7);
        $created = $service->createAccount('Notes', 0);
        $this->assertSame(101, $created['id']);
        $this->assertStringStartsWith('wdav7', $created['username']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertStringContainsString('INSERT INTO kd_webdav_account', $execCalls[0][1]);
        $this->assertTrue(password_verify($created['password'], $execCalls[0][2][':hash']));
        $db->rows['kd_webdav_account WHERE id=:id'] = ['id' => 101, 'uid' => 7, 'enabled' => 1];
        $rotated = $service->rotatePassword(101);
        $this->assertSame(101, $rotated['id']);
        $this->assertNotSame($created['password'], $rotated['password']);
        $service->toggleAccount(101);
        $toggleCalls = array_values(array_filter(
            $db->calls,
            static fn (array $c): bool => $c[0] === 'exec' && str_contains((string) $c[1], 'SET enabled=:enabled')
        ));
        $this->assertSame(0, $toggleCalls[0][2][':enabled']);
        $service->deleteAccount(101);
        $deleteCalls = array_values(array_filter(
            $db->calls,
            static fn (array $c): bool => $c[0] === 'exec' && str_contains((string) $c[1], 'DELETE FROM kd_webdav_account')
        ));
        $this->assertCount(1, $deleteCalls);
        $this->expectException(\InvalidArgumentException::class);
        $service->createAccount('', 0);
    }

    public function testWebDavXmlDocumentContainsFileProperties(): void
    {
        $hash = str_repeat('a', 32);
        $xml = WebDavXml::document([[
            'href' => '/webdav/demo.txt',
            'kind' => 'file',
            'row' => FileRecord::fromRow([
                'name' => 'demo.txt',
                'hash' => $hash,
                'size' => 10,
                'type' => 'txt',
                'addtime' => '2026-01-01 00:00:00',
                'lasttime' => null,
            ]),
        ]]);
        $this->assertStringContainsString('<d:href>/webdav/demo.txt</d:href>', $xml);
        $this->assertStringContainsString('<d:getcontentlength>10</d:getcontentlength>', $xml);
        $this->assertStringContainsString('"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"', $xml);
        $this->assertStringContainsString('text/plain', $xml);
    }

    public function testMessageServiceParameterizedSoftDeleteAndTitleCleaning(): void
    {
        $this->assertSame('配额到期提醒', MessageFormatter::cleanMessageTitle('系统通知：管理员回复：配额到期提醒'));
        $this->assertSame('消息', MessageFormatter::cleanMessageTitle('系统：'));
        $db = $this->fakeDb();
        $db->rows['WHERE id=:id'] = [
            'id' => 10,
            'sender_role' => 'user',
            'sender_uid' => 5,
            'recipient_uid' => 0,
            'recipient_role' => 'admin',
            'reply_to' => null,
            'is_deleted' => 0,
        ];
        $res = (new MessageService($db, []))->deleteThreadForUser(10, 5);
        $this->assertTrue($res->ok);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(1, $execCalls);
        $this->assertStringContainsString('WHERE id IN (:id_0)', $execCalls[0][1]);
        $this->assertSame([':id_0' => 10], $execCalls[0][2]);
    }
}
