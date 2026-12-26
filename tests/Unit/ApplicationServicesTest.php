<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\File\FileSortService;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

final class ApplicationServicesTest extends TestCase
{
    public function testServiceGroupsAreLazySharedAndTyped(): void
    {
        $session = new ArraySessionStore();
        $request = new Request(
            'GET',
            '/index.php',
            '/',
            '',
            [],
            [],
            [],
            [],
            ['SCRIPT_NAME' => '/index.php'],
            $session,
            '127.0.0.1',
            'https://example.com/'
        );
        $ctx = new ApplicationContext(
            $request,
            new FakeConnection(),
            ['title' => 'Test'],
            new FakeStorage(),
            new AuthContext(false, true, 7, ['uid' => 7, 'username' => 'tester']),
            $session,
            'hash'
        );
        $services = $ctx->services();

        $this->assertSame($services->file()->files(), $services->file()->files());
        $this->assertSame($services->user()->quota(), $services->user()->quota());
        $this->assertSame($services->billing()->cards(), $services->billing()->cards());
        $this->assertSame($services->admin()->settingsAdmin(), $services->admin()->settingsAdmin());
        $this->assertSame($services->user()->userInbox(), $services->user()->userInbox());
        $this->assertSame($services->billing()->shopOrders(), $services->billing()->shopOrders());
        $this->assertSame($services->admin()->messageAdmin(), $services->admin()->messageAdmin());
        $this->assertSame($services->user()->webDavAccounts(), $services->user()->webDavAccounts());
        $this->assertInstanceOf(FilePaymentService::class, $services->file()->filePayment());
        $this->assertSame($services->file()->fileSort(), $services->file()->fileSort());
        $this->assertInstanceOf(FileSortService::class, $services->file()->fileSort());
    }
}
