<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Api\CloudApiDrive;
use RainbowDrive\Api\CloudApiException;
use RainbowDrive\Message\MessageService;

require_once dirname(__DIR__, 2) . '/includes/api_core.php';

final class CloudApiDriveTest extends TestCase
{
    private function fakeDb(): object
    {
        return new class {
            public array $calls = [];
            public array $rows = [];
            public array $allRows = [];
            public mixed $columnValue = 0;
            public int $insertId = 101;

            public function getRow($sql, $params = null)
            {
                $this->calls[] = ['getRow', $sql, $params];
                foreach ($this->rows as $needle => $value) {
                    if (str_contains($sql, $needle)) {
                        return $value;
                    }
                }
                return false;
            }

            public function getAll($sql, $params = null)
            {
                $this->calls[] = ['getAll', $sql, $params];
                foreach ($this->allRows as $needle => $value) {
                    if (str_contains($sql, $needle)) {
                        return $value;
                    }
                }
                return [];
            }

            public function getColumn($sql, $params = null)
            {
                $this->calls[] = ['getColumn', $sql, $params];
                return $this->columnValue;
            }

            public function exec($sql, $params = null)
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function insert($table, $data)
            {
                $this->calls[] = ['insert', $table, $data];
                return $this->insertId;
            }

            public function lastInsertId(): int
            {
                return $this->insertId;
            }

            public function beginTransaction(): bool
            {
                return true;
            }

            public function commit(): bool
            {
                return true;
            }

            public function rollBack(): bool
            {
                return true;
            }
        };
    }

    public function testValidateNameRejectsEmptyAndIllegalCharacters(): void
    {
        $_SERVER['HTTP_HOST'] = 'example.com';
        $drive = new CloudApiDrive($this->fakeDb(), 7, []);

        $this->assertSame('report.pdf', $drive->validateName('  report.pdf  '));

        $this->expectException(CloudApiException::class);
        $drive->validateName('bad/name.txt');
    }

    public function testFormatFileBuildsExpectedShareAndDirectUrls(): void
    {
        $_SERVER['HTTP_HOST'] = 'drive.example.com';
        $drive = new CloudApiDrive($this->fakeDb(), 7, ['type_image' => 'png|jpg']);

        $formatted = $drive->formatFile([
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
        ]);

        $this->assertSame(42, $formatted['file_id']);
        $this->assertTrue($formatted['has_password']);
        $this->assertFalse($formatted['share_expired']);
        $this->assertStringContainsString('share.php?key=abc1234567890def', (string) $formatted['share_link']);
        $this->assertStringContainsString('file.php?hash=0123456789abcdef0123456789abcdef', (string) $formatted['direct_link']);
    }

    public function testRecyclePurgeDeletesSoftDeletedFile(): void
    {
        $_SERVER['HTTP_HOST'] = 'drive.example.com';
        $db = $this->fakeDb();
        $db->rows["lifecycle_status='deleted'"] = [
            'id' => 88,
            'uid' => 7,
            'hash' => 'abcdef0123456789abcdef0123456789',
            'size' => 1024,
            'lifecycle_status' => 'deleted',
        ];
        $drive = new CloudApiDrive($db, 7, []);

        $result = $drive->recyclePurge(['file_id' => 88]);

        $this->assertTrue($result['purged']);
        $this->assertSame(88, $result['file_id']);
        $this->assertSame('exec', $db->calls[1][0]);
        $this->assertStringContainsString('DELETE FROM pre_file', $db->calls[1][1]);
    }

    public function testMessageServiceParameterizedSoftDeleteAndTitleCleaning(): void
    {
        $this->assertSame('配额到期提醒', MessageService::cleanMessageTitle('系统通知：管理员回复：配额到期提醒'));
        $this->assertSame('消息', MessageService::cleanMessageTitle('系统：'));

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
        $res = MessageService::deleteThreadForUser($db, 10, 5);
        $this->assertTrue($res['ok']);
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(1, $execCalls);
        $this->assertStringContainsString('WHERE id IN (:id_0)', $execCalls[0][1]);
        $this->assertSame([':id_0' => 10], $execCalls[0][2]);
    }
}
