<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Core\App;
use RainbowDrive\Core\ArraySessionStore;
use RainbowDrive\Http\Request;
use RainbowDrive\Support\Security;

final class SecurityCsrfTest extends TestCase
{
    private ArraySessionStore $session;

    private array $originalServer = [];

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
        $_GET = [];
        $_POST = [];
        $_SESSION = [];
        unset($_SERVER['HTTP_X_CSRF_TOKEN']);
        App::reset();
        $this->session = new ArraySessionStore();
        App::setSession($this->session);
    }

    protected function tearDown(): void
    {
        App::reset();
        $_GET = [];
        $_POST = [];
        $_SESSION = [];
        $_SERVER = $this->originalServer;
    }

    private function makeRequest(array $post = [], array $server = []): Request
    {
        return new Request(
            'POST',
            '/index.php',
            '/',
            '',
            [],
            $post,
            [],
            [],
            array_merge(['HTTP_HOST' => 'example.com'], $server),
            $this->session,
            '127.0.0.1',
            'https://example.com/'
        );
    }

    public function testCsrfTokenPersistsInSessionStore(): void
    {
        $token = Security::csrfToken();

        $this->assertSame(64, strlen($token));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, $this->session->get('csrf_token'));
        $this->assertSame($token, Security::csrfToken());
    }

    public function testCsrfTokenReplacesInvalidStoredValue(): void
    {
        $this->session->set('csrf_token', 123);

        $token = Security::csrfToken();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, $this->session->get('csrf_token'));
    }

    public function testCsrfVerifyAcceptsPostFieldFromRequest(): void
    {
        $token = Security::csrfToken();
        App::setRequest($this->makeRequest(['csrf_token' => $token]));

        $this->assertTrue(Security::csrfVerify());
    }

    public function testCsrfVerifyAcceptsHeaderFromRequest(): void
    {
        $token = Security::csrfToken();
        App::setRequest($this->makeRequest([], ['HTTP_X_CSRF_TOKEN' => $token]));

        $this->assertTrue(Security::csrfVerify());
    }

    public function testCsrfVerifyRejectsInvalidMissingAndMismatchedTokens(): void
    {
        $token = Security::csrfToken();

        App::setRequest($this->makeRequest([], ['HTTP_X_CSRF_TOKEN' => 'wrong-token']));
        $this->assertFalse(Security::csrfVerify());

        App::setRequest($this->makeRequest());
        $this->assertFalse(Security::csrfVerify());

        App::setRequest($this->makeRequest(['csrf_token' => 'wrong'], ['HTTP_X_CSRF_TOKEN' => $token]));
        $this->assertFalse(Security::csrfVerify());

        App::setRequest($this->makeRequest(['csrf_token' => '']));
        $this->assertFalse(Security::csrfVerify());
    }

    public function testCsrfVerifyRejectsWhenSessionHasNoToken(): void
    {
        App::setRequest($this->makeRequest(['csrf_token' => 'anything']));

        $this->assertFalse(Security::csrfVerify());
        $this->assertFalse(Security::csrfVerify('anything'));
    }

    public function testCsrfVerifySupportsExplicitTokenWithoutRequest(): void
    {
        App::setRequest(null);
        $token = Security::csrfToken();

        $this->assertTrue(Security::csrfVerify($token));
        $this->assertFalse(Security::csrfVerify('wrong-token'));
        $this->assertFalse(Security::csrfVerify(''));
    }

    public function testCsrfVerifyWithoutRequestRejectsMissingToken(): void
    {
        App::setRequest(null);
        Security::csrfToken();

        $this->assertFalse(Security::csrfVerify());
    }

    public function testAuthcodeRoundTripAndTamperRejection(): void
    {
        $key = 'unit-test-key';
        $token = Security::authcode('payload-value', 'ENCODE', $key, 60);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{4}/', $token);
        $this->assertNotSame('payload-value', $token);
        $this->assertSame('payload-value', Security::authcode($token, 'DECODE', $key));
        $this->assertSame('', Security::authcode($token, 'DECODE', 'different-key'));

        $tampered = ($token[0] === '0' ? '1' : '0') . substr($token, 1);
        $this->assertSame('', Security::authcode($tampered, 'DECODE', $key));
    }

    public function testAuthcodeNeverExpiresWhenExpiryIsZero(): void
    {
        $token = Security::authcode('payload-value', 'ENCODE', 'unit-test-key');
        $this->assertSame('payload-value', Security::authcode($token, 'DECODE', 'unit-test-key'));
    }

    public function testRandomUsesRequestedLengthAndAlphabet(): void
    {
        $alphanumeric = Security::random(40);
        $numeric = Security::random(16, 1);

        $this->assertSame(40, strlen($alphanumeric));
        $this->assertMatchesRegularExpression('/^[0-9a-zA-Z]+$/', $alphanumeric);
        $this->assertSame(16, strlen($numeric));
        $this->assertMatchesRegularExpression('/^[0-9]+$/', $numeric);
        $this->assertSame('', Security::random(0));
    }

    public function testPasswordHashHelpers(): void
    {
        $hash = Security::hashPasswordBcrypt('correct-horse');
        $this->assertTrue(Security::isPasswordHash($hash));
        $this->assertTrue(Security::verifyPasswordBcrypt('correct-horse', $hash));
        $this->assertFalse(Security::verifyPasswordBcrypt('wrong', $hash));
        $this->assertFalse(Security::isPasswordHash('plain-text'));
    }
}
