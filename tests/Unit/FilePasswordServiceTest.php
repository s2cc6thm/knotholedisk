<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use InvalidArgumentException;
use RainbowDrive\File\FileRecord;
use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FilePasswordService;
use RainbowDrive\Tests\Support\FakeConnection;

final class FilePasswordServiceTest extends TestCase
{
    public function testHashForStorageHashesValidPasswordAndReturnsNullOnEmpty(): void
    {
        $this->assertNull(FilePasswordService::hashForStorage('   '));

        $hash = FilePasswordService::hashForStorage('secret123');
        $this->assertNotNull($hash);
        $this->assertNotSame('secret123', $hash);
        $this->assertTrue(FilePasswordService::verify('secret123', $hash));
        $this->assertFalse(FilePasswordService::verify('wrong', $hash));
        $this->assertSame('', FilePasswordService::readablePassword($hash));
    }

    public function testRejectsTooShortPassword(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FilePasswordService::hashForStorage('123');
    }

    public function testVerifySupportsLegacyPlaintextAndReadablePassword(): void
    {
        $this->assertTrue(FilePasswordService::verify('abcd', 'abcd'));
        $this->assertFalse(FilePasswordService::verify('abce', 'abcd'));
        $this->assertSame('abcd', FilePasswordService::readablePassword('abcd'));
        $this->assertTrue(FilePasswordService::verify('', null));
    }

    public function testUpdateSingleValidatesOldPasswordAndStoresHash(): void
    {
        $db = new FakeConnection();
        $service = new FilePasswordService($db);
        $existingHash = FilePasswordService::hashForStorage('oldpass');
        $row = FileRecord::fromRow(['id' => 15, 'pwd' => $existingHash]);

        $this->assertTrue($service->updateSingle($row, 'newpass99', 'oldpass'));
        $execCalls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'exec'));
        $this->assertCount(1, $execCalls);
        $stored = (string) ($execCalls[0][2][':pwd'] ?? '');
        $this->assertTrue(FilePasswordService::verify('newpass99', $stored));
        $this->assertNotSame('newpass99', $stored);
    }

    public function testUpdateSingleRejectsWrongOldPassword(): void
    {
        $db = new FakeConnection();
        $service = new FilePasswordService($db);
        $row = FileRecord::fromRow(['id' => 15, 'pwd' => FilePasswordService::hashForStorage('oldpass')]);

        $this->expectException(InvalidArgumentException::class);
        $service->updateSingle($row, 'newpass99', 'wrong-old');
    }

    public function testUpdateBatchStoresConsistentHashAcrossFiles(): void
    {
        $db = new FakeConnection();
        $db->affectedRows = 2;
        $service = new FilePasswordService($db);

        $affected = $service->updateBatch(7, [10, 11, 10, 0], 'batch888');
        $this->assertSame(2, $affected);
        $calls = array_values(array_filter($db->calls, static fn (array $c): bool => $c[0] === 'execAffected'));
        $this->assertCount(1, $calls);
        $stored = (string) ($calls[0][2][':pwd'] ?? '');
        $this->assertTrue(FilePasswordService::verify('batch888', $stored));
        $this->assertNotSame('batch888', $stored);
    }
}
