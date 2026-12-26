<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\App;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Security\HumanVerify;
use KnotholeDisk\Security\VerifyConfig;
use KnotholeDisk\Support\Http;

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
        HumanVerify::resetCustomVerifiers();
    }

    protected function tearDown(): void
    {
        HumanVerify::resetCustomVerifiers();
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
    public function testCheckRefererHostUsesInjectedRequestHeaders(): void
    {
        $_SERVER['HTTP_HOST'] = 'evil.example';
        $_SERVER['HTTP_ORIGIN'] = 'https://evil.example';

        $makeRequest = static function (array $headers): Request {
            $server = [];
            foreach ($headers as $name => $value) {
                $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
            }
            return new Request(
                'POST',
                '/upload.php',
                '/upload.php',
                '',
                [],
                [],
                [],
                [],
                $server,
                new ArraySessionStore(),
                '203.0.113.5',
                'https://example.com/'
            );
        };

        $this->assertTrue(Http::checkRefererHost($makeRequest([
            'Host' => 'Example.COM:8080',
            'Origin' => 'https://example.com',
        ])));

        $this->assertFalse(Http::checkRefererHost($makeRequest([
            'Host' => 'example.com',
            'Origin' => 'https://evil.example',
        ])));

        $this->assertTrue(Http::checkRefererHost($makeRequest([
            'Host' => 'example.com',
            'Referer' => 'https://example.com:8443/upload.php',
        ])));

        $this->assertFalse(Http::checkRefererHost($makeRequest([
            'Host' => 'example.com',
            'Referer' => 'https://evil.example/upload.php',
        ])));

        $this->assertTrue(Http::checkRefererHost($makeRequest([
            'Host' => 'example.com',
        ])));

        $this->assertFalse(Http::checkRefererHost($makeRequest([
            'Origin' => 'https://example.com',
        ])));
    }

    public function testHumanVerifyCustomVerifierRegistrationAndDispatch(): void
    {
        $captured = [];
        HumanVerify::registerVerifier(
            'Enterprise-Risk',
            static function (mixed $payload, string $action, ?string $clientIp) use (&$captured): bool {
                $captured = [$payload, $action, $clientIp];
                return is_array($payload) && (int) ($payload['score'] ?? 0) >= 60;
            }
        );

        $this->assertTrue(HumanVerify::hasCustomVerifier('enterprise-risk'));
        $this->assertTrue(HumanVerify::verifyWithProvider('Enterprise-Risk', ['score' => 90], 'login', '198.51.100.7'));
        $this->assertSame([['score' => 90], 'login', '198.51.100.7'], $captured);
        $this->assertFalse(HumanVerify::verifyWithProvider('enterprise-risk', ['score' => 10], 'login'));
        $this->assertFalse(HumanVerify::verifyWithProvider('unknown-provider', ['score' => 90], 'login'));

        HumanVerify::unregisterVerifier('enterprise-risk');
        $this->assertFalse(HumanVerify::hasCustomVerifier('enterprise-risk'));
        $this->assertFalse(HumanVerify::verifyWithProvider('enterprise-risk', ['score' => 90], 'login'));

        HumanVerify::registerVerifier('first', static fn (): bool => true);
        HumanVerify::registerVerifier('second', static fn (): bool => true);
        HumanVerify::resetCustomVerifiers();
        $this->assertFalse(HumanVerify::hasCustomVerifier('first'));
        $this->assertFalse(HumanVerify::hasCustomVerifier('second'));
    }

    public function testHumanVerifyUsesRegisteredCustomProviderFromConfig(): void
    {
        $receivedClientIp = null;
        HumanVerify::registerVerifier(
            'custom-risk',
            static function (mixed $payload, string $action, ?string $clientIp) use (&$receivedClientIp): bool {
                $receivedClientIp = $clientIp;
                return is_array($payload)
                    && ($payload['decision'] ?? '') === 'pass'
                    && $action === 'publish';
            },
            static fn (VerifyConfig $config): array => [
                'challenge_url' => 'https://risk.example.com/challenge',
                'raw_provider' => $config->rawProvider,
            ]
        );

        $verify = new HumanVerify(VerifyConfig::fromArray(['verify_provider' => 'custom-risk']), '192.0.2.44');

        $this->assertSame('custom-risk', $verify->provider());
        $this->assertTrue($verify->isEnabled());
        $this->assertTrue($verify->isConfigured('custom-risk'));
        $this->assertSame([
            'enabled' => true,
            'provider' => 'custom-risk',
            'challenge_url' => 'https://risk.example.com/challenge',
            'raw_provider' => 'custom-risk',
        ], $verify->clientConfig());
        $this->assertTrue($verify->verify(['decision' => 'pass'], 'publish'));
        $this->assertSame('192.0.2.44', $receivedClientIp);
        $this->assertFalse($verify->verify(['decision' => 'block'], 'publish'));

        HumanVerify::registerVerifier('custom-risk', static function (): bool {
            throw new \RuntimeException('verifier failure');
        });
        $this->assertFalse($verify->verify(['decision' => 'pass'], 'publish'));
    }
}
