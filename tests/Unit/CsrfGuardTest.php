<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Security\CsrfGuard;

final class CsrfGuardTest extends TestCase
{
    private ArraySessionStore $session;

    protected function setUp(): void
    {
        $this->session = new ArraySessionStore();
    }

    private function guard(array $post = [], array $server = []): CsrfGuard
    {
        $request = new Request(
            'POST',
            '/index.php',
            '/index.php',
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
        return new CsrfGuard($request, $this->session);
    }

    public function testTokenIsCreatedAndPersisted(): void
    {
        $guard = $this->guard();
        $token = $guard->token();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame($token, $this->session->get('csrf_token'));
        $this->assertSame($token, $guard->token());
    }

    public function testPostTokenTakesPriorityOverHeader(): void
    {
        $guard = $this->guard(['csrf_token' => 'post-token'], ['HTTP_X_CSRF_TOKEN' => 'header-token']);

        $this->assertSame('post-token', $guard->requestToken());
    }

    public function testHeaderTokenIsAcceptedWhenPostTokenIsMissing(): void
    {
        $this->session->set('csrf_token', 'header-token');
        $guard = $this->guard([], ['HTTP_X_CSRF_TOKEN' => 'header-token']);

        $this->assertTrue($guard->verifyRequest());
    }

    public function testInvalidAndEmptyTokensAreRejected(): void
    {
        $this->session->set('csrf_token', 'valid-token');

        $this->assertFalse($this->guard(['csrf_token' => 'wrong'])->verifyToken());
        $this->assertFalse($this->guard(['csrf_token' => ''])->verifyToken());
        $this->assertFalse($this->guard()->verifyToken(''));
        $this->assertTrue($this->guard(['csrf_token' => 'valid-token'])->verifyToken());
    }

    public function testVerifyRequestChecksOriginAndTokenTogether(): void
    {
        $this->session->set('csrf_token', 'valid-token');

        $sameOrigin = $this->guard(['csrf_token' => 'valid-token'], ['HTTP_ORIGIN' => 'https://example.com']);
        $wrongOrigin = $this->guard(['csrf_token' => 'valid-token'], ['HTTP_ORIGIN' => 'https://attacker.test']);

        $this->assertTrue($sameOrigin->verifyRequest());
        $this->assertFalse($wrongOrigin->verifyRequest());
        $this->assertTrue($wrongOrigin->verifyRequest(false));
        $this->assertFalse($this->guard(['csrf_token' => 'bad'])->verifyRequest());
    }

    public function testRefererIsCheckedWhenOriginIsAbsent(): void
    {
        $this->session->set('csrf_token', 'valid-token');

        $matching = $this->guard(['csrf_token' => 'valid-token'], ['HTTP_REFERER' => 'https://example.com/page']);
        $mismatching = $this->guard(['csrf_token' => 'valid-token'], ['HTTP_REFERER' => 'https://attacker.test/page']);

        $this->assertTrue($matching->verifyRequest());
        $this->assertFalse($mismatching->verifyRequest());
    }
}
