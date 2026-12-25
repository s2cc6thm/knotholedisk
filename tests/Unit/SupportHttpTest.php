<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Core\App;
use RainbowDrive\Support\Http;

final class SupportHttpTest extends TestCase
{
    private array $originalServer = [];

    private array $originalGet = [];

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
        $this->originalGet = $_GET;
        $_SERVER = [];
        $_GET = [];
        App::reset();
    }

    protected function tearDown(): void
    {
        App::reset();
        $_SERVER = $this->originalServer;
        $_GET = $this->originalGet;
    }

    public function testCheckRefererHostMatchesNormalizedHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'Example.COM:8080';
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_ORIGIN'] = 'https://example.com';
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';
        $this->assertFalse(Http::checkRefererHost());

        unset($_SERVER['HTTP_ORIGIN']);
        $_SERVER['HTTP_REFERER'] = 'https://example.com:8443/upload.php';
        $this->assertTrue(Http::checkRefererHost());

        $_SERVER['HTTP_REFERER'] = 'https://evil.example/upload.php';
        $this->assertFalse(Http::checkRefererHost());

        $_SERVER['HTTP_REFERER'] = 'not-a-url';
        $this->assertFalse(Http::checkRefererHost());
    }

    public function testIsHttpsDetectsServerAndProxySignals(): void
    {
        $this->assertFalse(Http::isHttps());

        $_SERVER['SERVER_PORT'] = 443;
        $this->assertTrue(Http::isHttps());
        $_SERVER = [];

        $_SERVER['HTTPS'] = 'on';
        $this->assertTrue(Http::isHttps());
        $_SERVER = [];

        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
        $this->assertTrue(Http::isHttps());
        $_SERVER = [];

        $_SERVER['HTTP_X_CLIENT_SCHEME'] = 'https';
        $this->assertTrue(Http::isHttps());
        $_SERVER = [];

        $_SERVER['HTTP_FRONT_END_HTTPS'] = 'off';
        $this->assertFalse(Http::isHttps());
    }

    public function testRealIpHonorsTrustedProxyConfiguration(): void
    {
        App::setConf([
            'ip_type' => 0,
            'trusted_proxy_ips' => '10.0.0.1, 192.168.1.1',
        ]);
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.7, 192.168.1.1';

        $this->assertSame('203.0.113.7', Http::realIp());

        $_SERVER['REMOTE_ADDR'] = '198.51.100.9';
        $this->assertSame('198.51.100.9', Http::realIp());

        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.8';
        $this->assertSame('203.0.113.8', Http::realIp(1));

        $this->assertSame('10.0.0.1', Http::realIp(2));

        $_SERVER['REMOTE_ADDR'] = 'invalid-ip';
        $this->assertSame('', Http::realIp());
    }

    public function testCheckIfActiveMatchesScriptNameOrQueryParam(): void
    {
        $_SERVER['SCRIPT_NAME'] = '/admin/index.php';

        $this->assertSame('active', Http::checkIfActive('index,home'));
        $this->assertNull(Http::checkIfActive('other'));

        $_SERVER['SCRIPT_NAME'] = '/admin/other.php';
        $_GET['m'] = 'index';

        $this->assertSame('active', Http::checkIfActive('index'));
        $this->assertNull(Http::checkIfActive('missing'));
    }
}
