<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\OrderStatus;
use KnotholeDisk\Billing\PaymentType;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Security\HtmlSanitizer;
use KnotholeDisk\Storage\Driver\LocalStorage;
use KnotholeDisk\Storage\StorageFactory;
use KnotholeDisk\Support\Asset;
use KnotholeDisk\Support\View;
use KnotholeDisk\Tests\Support\FakeStorage;

final class StorageFactoryAndEnumsTest extends TestCase
{
    protected function tearDown(): void
    {
        StorageFactory::resetCustomDrivers();
    }

    public function testStorageFactoryFallsBackToLocalWhenCloudConfigIncomplete(): void
    {
        $driver = StorageFactory::create('oss', ['filepath' => '']);
        $this->assertInstanceOf(LocalStorage::class, $driver);
        $this->assertFalse(StorageFactory::isConfigValid('oss', ['oss_ak' => 'only-ak']));
        $this->assertTrue(StorageFactory::isConfigValid('local', []));
        $this->assertTrue(StorageFactory::isCloud(['storage' => 'oss']));
        $this->assertFalse(StorageFactory::isCloud(['storage' => 'local']));
        $this->assertTrue(StorageFactory::isRangeSupported(['storage' => 'local']));
        $this->assertFalse(StorageFactory::isRangeSupported(['storage' => 'upyun']));
        $this->assertInstanceOf(LocalStorage::class, StorageFactory::create('sae', ['filepath' => '']));
        $this->assertInstanceOf(LocalStorage::class, StorageFactory::create('ace', ['filepath' => '']));
        $this->assertFalse(StorageFactory::isCloud(['storage' => 'sae']));
        $this->assertFalse(StorageFactory::isCloud(['storage' => 'ace']));
        $this->assertFalse(StorageFactory::isConfigValid('sae', []));
        $this->assertFalse(StorageFactory::isConfigValid('ace', []));
    }

    public function testCustomStorageDriverRegistrationAndReset(): void
    {
        StorageFactory::registerDriver(
            'MinIO',
            static fn (array $conf): FakeStorage => new FakeStorage(),
            static fn (array $conf): bool => !empty($conf['bucket']),
            true,
            true
        );

        $this->assertTrue(StorageFactory::isConfigValid('minio', ['bucket' => 'demo']));
        $this->assertFalse(StorageFactory::isConfigValid('minio', []));
        $this->assertTrue(StorageFactory::isCloud(['storage' => 'minio']));
        $this->assertTrue(StorageFactory::isRangeSupported(['storage' => 'minio']));
        $this->assertInstanceOf(FakeStorage::class, StorageFactory::create('minio', ['bucket' => 'demo']));
        $this->assertInstanceOf(LocalStorage::class, StorageFactory::create('minio', ['filepath' => '']));

        StorageFactory::unregisterDriver('minio');
        $this->assertFalse(StorageFactory::isCloud(['storage' => 'minio']));
        $this->assertFalse(StorageFactory::isConfigValid('minio', ['bucket' => 'demo']));

        StorageFactory::registerDriver('s3compat', static fn (array $conf): FakeStorage => new FakeStorage());
        StorageFactory::resetCustomDrivers();
        $this->assertFalse(StorageFactory::isCloud(['storage' => 's3compat']));
    }

    public function testLocalStorageGetinfoReturnsIntegerContentLength(): void
    {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kd_storage_test_' . bin2hex(random_bytes(4));
        $this->assertTrue(mkdir($root, 0700, true));
        $path = $root . DIRECTORY_SEPARATOR . 'sample.txt';
        file_put_contents($path, 'hello');

        try {
            $storage = new LocalStorage($root);
            $info = $storage->getinfo('sample.txt');
            $this->assertIsArray($info);
            $this->assertSame(5, $info['length']);
            $this->assertSame(5, $info['content-length']);
        } finally {
            @unlink($path);
            @rmdir($root);
        }
    }

    public function testLocalStorageRejectsPathTraversalKeys(): void
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kd_storage_guard_' . bin2hex(random_bytes(4));
        $root = $base . DIRECTORY_SEPARATOR . 'store';
        $this->assertTrue(mkdir($root, 0700, true));
        $secret = $base . DIRECTORY_SEPARATOR . 'secret.txt';
        $upload = $base . DIRECTORY_SEPARATOR . 'upload.txt';
        file_put_contents($secret, 'secret');
        file_put_contents($upload, 'payload');

        try {
            $storage = new LocalStorage($root);
            $this->assertFalse($storage->exists('../secret.txt'));
            $this->assertFalse($storage->get('../secret.txt'));
            $this->assertFalse($storage->delete('../secret.txt'));
            $this->assertFalse($storage->upload('../moved.txt', $upload));
            $this->assertFalse($storage->savefile('..\\moved.txt', $upload));
            $this->assertTrue(is_file($secret));
            $this->assertTrue(is_file($upload));
            $this->assertFalse(is_file($base . DIRECTORY_SEPARATOR . 'moved.txt'));
            $this->assertFalse(is_file($root . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'moved.txt'));
        } finally {
            @unlink($secret);
            @unlink($upload);
            @rmdir($root);
            @rmdir($base);
        }
    }

    public function testDomainEnumsExposeConsistentLabelsAndValidation(): void
    {
        $this->assertSame(0, ApiCode::OK->value);
        $this->assertSame(-9, ApiCode::INTERNAL_ERROR->value);
        $this->assertTrue(OrderStatus::PENDING_PAYMENT->isReviewable());
        $this->assertTrue(OrderStatus::PENDING_REVIEW->isReviewable());
        $this->assertFalse(OrderStatus::PAID->isReviewable());
        $this->assertSame('已完成', OrderStatus::labelFor('paid'));
        $this->assertTrue(PaymentType::isValid('wallet'));
        $this->assertFalse(PaymentType::isValid('crypto'));
    }

    public function testHtmlSanitizerAndViewEscapeStripUnsafePayloads(): void
    {
        $dirty = '<p>Hello ' . '<' . 'script>alert(1)<' . '/script><a href="javascript:alert(1)">bad</a><a href="https://example.com">good</a></p>';
        $clean = HtmlSanitizer::sanitize($dirty);
        $this->assertStringNotContainsString('<' . 'script', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
        $this->assertStringContainsString('href="https://example.com"', $clean);

        $this->assertSame('&lt;b&gt;&quot;x&quot;&lt;/b&gt;', View::e('<b>"x"</b>'));
        $this->assertStringStartsWith('https://', Asset::cdn('jquery_js'));
    }
}
