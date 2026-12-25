<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\OrderStatus;
use RainbowDrive\Billing\PaymentType;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Security\HtmlSanitizer;
use RainbowDrive\Storage\Driver\LocalStorage;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\Asset;
use RainbowDrive\Support\View;

final class StorageFactoryAndEnumsTest extends TestCase
{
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
