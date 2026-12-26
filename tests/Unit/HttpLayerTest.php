<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Core\App;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\FileRequestParser;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

final class HttpLayerTest extends TestCase
{

    private function makeRequest(
        array $query = [],
        array $post = [],
        array $server = [],
        string $method = 'GET',
        string $pathInfo = '',
        string $requestUri = '/'
    ): Request {
        return new Request(
            $method,
            '/index.php',
            $requestUri,
            $pathInfo,
            $query,
            $post,
            ['upload' => ['name' => 'a.txt', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 3]],
            ['sid' => 'abc'],
            array_merge(['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/index.php'], $server),
            new ArraySessionStore(),
            '127.0.0.1',
            'https://example.com/'
        );
    }

    private function makeContext(
        Request $request,
        ?FakeConnection $db = null,
        array $conf = [],
        bool $admin = false,
        bool $user = false
    ): ApplicationContext {
        return new ApplicationContext(
            $request,
            $db ?? new FakeConnection(),
            $conf,
            new FakeStorage(),
            new AuthContext($admin, $user, $user ? 9 : 0, $user ? ['uid' => 9, 'username' => 'demo'] : null, $admin ? 'admin' : ''),
            $request->session,
            'test-salt'
        );
    }

    public function testAdminLoginPageRendersCsrfToken(): void
    {
        $request = $this->makeRequest([], [], ['SCRIPT_NAME' => '/admin/login.php']);
        $context = $this->makeContext($request, null, ['title' => '测试站'], false);
        $token = $context->csrf()->token();
        $response = (new \KnotholeDisk\Http\Admin\LoginController($context))->handle();
        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('name="csrf_token" value="' . $token . '"', $response->body());
        $this->assertStringNotContainsString('code.php', $response->body());
    }

    public function testUserLogoutRequiresValidCsrfPost(): void
    {
        $session = new ArraySessionStore();
        $_COOKIE['user_token'] = 'retained';
        $getRequest = new Request('GET', '/user/login.php', '/user/login.php?logout=1', '', ['logout' => '1'], [], [], [], ['HTTP_HOST' => 'example.com'], $session, '127.0.0.1', 'https://example.com/');
        $getContext = $this->makeContext($getRequest, null, ['userlogin' => 1], false, true);
        $response = (new \KnotholeDisk\Http\User\LoginController($getContext))->handle();
        $this->assertSame(200, $response->status());
        $this->assertSame('retained', $_COOKIE['user_token']);

        $session->set('csrf_token', 'logout-token');
        $postRequest = new Request('POST', '/user/login.php', '/user/login.php', '', [], ['logout' => '1', 'csrf_token' => 'logout-token'], [], [], ['HTTP_HOST' => 'example.com'], $session, '127.0.0.1', 'https://example.com/');
        $postContext = $this->makeContext($postRequest, null, ['userlogin' => 1], false, true);
        $postResponse = (new \KnotholeDisk\Http\User\LoginController($postContext))->handle();
        $this->assertSame(200, $postResponse->status());
        $this->assertArrayNotHasKey('user_token', $_COOKIE);
    }

    public function testAdminLogoutRequiresValidCsrfPost(): void
    {
        $session = new ArraySessionStore();
        $_COOKIE['admin_token'] = 'retained';
        $getRequest = new Request('GET', '/admin/login.php', '/admin/login.php?logout=1', '', ['logout' => '1'], [], [], [], ['HTTP_HOST' => 'example.com'], $session, '127.0.0.1', 'https://example.com/');
        $getContext = $this->makeContext($getRequest, null, [], true);
        $getResponse = (new \KnotholeDisk\Http\Admin\LoginController($getContext))->handle();
        $this->assertSame(200, $getResponse->status());
        $this->assertSame('retained', $_COOKIE['admin_token']);

        $session->set('csrf_token', 'admin-logout-token');
        $postRequest = new Request('POST', '/admin/login.php', '/admin/login.php', '', [], ['logout' => '1', 'csrf_token' => 'admin-logout-token'], [], [], ['HTTP_HOST' => 'example.com'], $session, '127.0.0.1', 'https://example.com/');
        $postContext = $this->makeContext($postRequest, null, [], true);
        $postResponse = (new \KnotholeDisk\Http\Admin\LoginController($postContext))->handle();
        $this->assertSame(200, $postResponse->status());
        $this->assertArrayNotHasKey('admin_token', $_COOKIE);
    }

    public function testRequestAccessorsNormalizeTypesAndHeaders(): void
    {
        $request = $this->makeRequest(
            ['kw' => ' demo ', 'page' => '3', 'flag' => ['x']],
            ['name' => ' report.pdf ', 'price' => '9.5'],
            ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_RANGE' => 'bytes=0-10'],
            'POST'
        );

        $this->assertTrue($request->isPost());
        $this->assertTrue($request->isAjax());
        $this->assertTrue($request->acceptsJson());
        $this->assertSame('demo', $request->queryString('kw'));
        $this->assertSame(3, $request->queryInt('page'));
        $this->assertSame('', $request->queryString('flag'));
        $this->assertSame('report.pdf', $request->postString('name'));
        $this->assertSame('9.5', $request->inputString('price'));
        $this->assertSame('3', $request->inputString('page'));
        $this->assertSame('bytes=0-10', $request->header('Range'));
        $this->assertSame('abc', $request->cookie('sid'));
        $this->assertSame('a.txt', $request->file('upload')['name'] ?? null);
    }

    public function testResponseFactoriesProduceExpectedStatusAndPayload(): void
    {
        $json = Response::json(['code' => 0, 'msg' => 'ok', 'data' => ['id' => 1]]);
        $this->assertSame(200, $json->status());
        $decoded = json_decode($json->body(), true);
        $this->assertSame(0, $decoded['code']);
        $this->assertSame(1, $decoded['data']['id']);

        $error = Response::jsonError('失败了', -2, 422);
        $this->assertSame(422, $error->status());
        $this->assertSame(-2, json_decode($error->body(), true)['code']);

        $redirect = Response::redirect('login.php');
        $this->assertSame(302, $redirect->status());

        $text = Response::text('Forbidden', 403)->withHeader('X-Test', '1');
        $this->assertSame(403, $text->status());
        $this->assertSame('Forbidden', $text->body());

        $empty = Response::empty(204);
        $this->assertSame(204, $empty->status());
        $this->assertSame('', $empty->body());
    }

    public function testFileRequestParserResolvesQueryAndLegacyPaths(): void
    {
        [$hash, $pwd] = FileRequestParser::resolve(
            $this->makeRequest(['hash' => '0123456789abcdef0123456789abcdef.png', 'pwd' => 'secret']),
            true
        );
        $this->assertSame('0123456789abcdef0123456789abcdef', $hash);
        $this->assertSame('secret', $pwd);

        [$hash2, $pwd2] = FileRequestParser::resolve(
            $this->makeRequest([], [], [], 'GET', '/abcdef0123456789abcdef0123456789.zip'),
            true
        );
        $this->assertSame('abcdef0123456789abcdef0123456789', $hash2);
        $this->assertNull($pwd2);

        [$hash3, $pwd3] = FileRequestParser::resolve(
            $this->makeRequest([], [], [], 'GET', '/abcdef0123456789abcdef0123456789&pwd=pass', '/down.php'),
            false
        );
        $this->assertSame('abcdef0123456789abcdef0123456789', $hash3);
        $this->assertSame('pass', $pwd3);
    }

    public function testCenterControllerResolvesRequestedView(): void
    {
        $controller = new \KnotholeDisk\Http\User\CenterController($this->makeContext($this->makeRequest()));
        $method = new \ReflectionMethod($controller, 'resolveView');
        $method->setAccessible(true);
        foreach ([
            [[], 'dashboard'],
            [['view' => 'profile'], 'profile'],
            [['view' => 'quota'], 'quota'],
            [['view' => 'redeem'], 'redeem'],
            [['view' => 'security'], 'security'],
            [['view' => 'unknown'], 'dashboard'],
        ] as [$query, $expected]) {
            $this->assertSame($expected, $method->invoke($controller, $this->makeRequest($query)));
        }
    }

    public function testCronRecycleRejectsInvalidToken(): void
    {
        $request = $this->makeRequest(['token' => 'wrong']);
        $controller = new \KnotholeDisk\Http\Web\CronRecycleController($this->makeContext($request, null, ['recycle_cron_token' => 'expected']));
        $response = $controller->handle();
        $this->assertSame(403, $response->status());
        $this->assertStringContainsString('Forbidden', $response->body());
    }

    public function testAjaxControllerRejectsUnknownAndNonPostWriteActions(): void
    {
        $unknown = new \KnotholeDisk\Http\Web\AjaxController(
            $this->makeContext($this->makeRequest(['act' => 'not_exists']))
        );
        $unknownResponse = $unknown->handle();
        $this->assertSame(-4, json_decode($unknownResponse->body(), true)['code']);

        foreach (['delete_file', 'set_file_price'] as $act) {
            $writeOnGet = new \KnotholeDisk\Http\Web\AjaxController(
                $this->makeContext($this->makeRequest(['act' => $act]))
            );
            $writeResponse = $writeOnGet->handle();
            $this->assertSame('仅支持 POST 请求', json_decode($writeResponse->body(), true)['msg']);
        }
    }

    public function testSortItemsUsesPostCsrfAndLoginGuards(): void
    {
        $getRequest = $this->makeRequest(['act' => 'sort_items']);
        App::setSession($getRequest->session);
        App::setRequest($getRequest);
        $get = new \KnotholeDisk\Http\Web\AjaxController($this->makeContext($getRequest));
        $this->assertSame('仅支持 POST 请求', json_decode($get->handle()->body(), true)['msg']);

        $session = new ArraySessionStore();
        $session->set('csrf_token', 'valid-token');
        $postRequest = new Request(
            'POST', '/ajax.php', '/ajax.php?act=sort_items', '', ['act' => 'sort_items'],
            ['type' => 'file', 'folder_id' => '0', 'ids' => ['1'], 'csrf_token' => 'valid-token'],
            [], [], ['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/ajax.php'], $session,
            '127.0.0.1', 'https://example.com/'
        );
        App::setSession($session);
        App::setRequest($postRequest);
        $controller = new \KnotholeDisk\Http\Web\AjaxController($this->makeContext($postRequest));
        $response = $controller->handle();
        $this->assertSame('请先登录', json_decode($response->body(), true)['msg']);

        $invalidCsrfRequest = new Request(
            'POST', '/ajax.php', '/ajax.php?act=sort_items', '', ['act' => 'sort_items'],
            ['type' => 'file', 'folder_id' => '0', 'ids' => ['1'], 'csrf_token' => 'invalid-token'],
            [], [], ['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/ajax.php'], $session,
            '127.0.0.1', 'https://example.com/'
        );
        App::setRequest($invalidCsrfRequest);
        $csrfController = new \KnotholeDisk\Http\Web\AjaxController($this->makeContext($invalidCsrfRequest));
        $this->assertSame('CSRF TOKEN ERROR', json_decode($csrfController->handle()->body(), true)['msg']);

        $guestAction = new \KnotholeDisk\Http\Actions\FilesActionController($this->makeContext($postRequest));
        $this->assertSame('请先登录', json_decode($guestAction->dispatch('sort_items')->body(), true)['msg']);

        $userSession = new ArraySessionStore();
        $userSession->set('csrf_token', 'valid-token');
        $userRequest = new Request(
            'POST', '/ajax.php', '/ajax.php?act=sort_items', '', ['act' => 'sort_items'],
            ['type' => 'file', 'folder_id' => '0', 'ids' => ['8', '4'], 'csrf_token' => 'valid-token'],
            [], [], ['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => '/ajax.php'], $userSession,
            '127.0.0.1', 'https://example.com/'
        );
        $sortDb = new FakeConnection();
        $sortDb->allRows['SELECT id FROM kd_file'] = [['id' => 4], ['id' => 8]];
        App::setSession($userSession);
        App::setRequest($userRequest);
        $sortController = new \KnotholeDisk\Http\Web\AjaxController($this->makeContext($userRequest, $sortDb, [], false, true));
        $sortResponse = $sortController->handle();
        $this->assertSame('排序已保存', json_decode($sortResponse->body(), true)['msg']);
        App::reset();
    }

    public function testAdminUserAndAnnouncementPostsRequireSameOriginCsrf(): void
    {
        $session = new ArraySessionStore();
        $session->set('csrf_token', 'valid-token');
        $userRequest = new Request(
            'POST', '/admin/user.php', '/admin/user.php', '', [], ['do' => 'batch', 'csrf_token' => 'valid-token'], [], [],
            ['HTTP_HOST' => 'example.com', 'HTTP_ORIGIN' => 'https://attacker.test'], $session,
            '127.0.0.1', 'https://example.com/'
        );
        $user = new \KnotholeDisk\Http\Admin\UserController($this->makeContext($userRequest, null, [], true));
        $this->assertSame(403, $user->handle()->status());

        $announcementRequest = new Request(
            'POST', '/admin/set.php', '/admin/set.php?mode=announcement', '', ['mode' => 'announcement'],
            ['do' => 'delete', 'id' => '1', 'csrf_token' => 'invalid-token'], [], [],
            ['HTTP_HOST' => 'example.com', 'HTTP_ORIGIN' => 'https://example.com'], $session,
            '127.0.0.1', 'https://example.com/'
        );
        $announcement = new \KnotholeDisk\Http\Admin\SetController($this->makeContext($announcementRequest, null, [], true));
        $this->assertSame(403, $announcement->handle()->status());
    }

    public function testDownloadControllerReturnsNotFoundForUnknownHash(): void
    {
        $controller = new \KnotholeDisk\Http\Web\DownloadController(
            $this->makeContext($this->makeRequest(['hash' => '0123456789abcdef0123456789abcdef']))
        );
        $response = $controller->handle();
        $this->assertSame(404, $response->status());
        $this->assertSame('404 Not Found', $response->body());
    }

    public function testFileControllerRedirectsWithoutHashAndFilePayRequiresLogin(): void
    {
        $fileController = new \KnotholeDisk\Http\Web\FileController($this->makeContext($this->makeRequest()));
        $this->assertSame(302, $fileController->handle()->status());

        $payController = new \KnotholeDisk\Http\Pay\CreateOrderController($this->makeContext($this->makeRequest()));
        $this->assertSame(302, $payController->handle()->status());
    }

    public function testAdminFileControllerRejectsGuest(): void
    {
        $controller = new \KnotholeDisk\Http\Admin\FileController($this->makeContext($this->makeRequest()));
        $this->expectException(\KnotholeDisk\Core\UnauthenticatedException::class);
        $controller->handle();
    }

    public function testToastRedirectReturnedWhenUserSystemDisabled(): void
    {
        foreach ([
            new \KnotholeDisk\Http\User\LoginController($this->makeContext($this->makeRequest(), null, [])),
            new \KnotholeDisk\Http\User\RegisterController($this->makeContext($this->makeRequest(), null, [])),
        ] as $controller) {
            $response = $controller->handle();
            $this->assertSame(200, $response->status());
            $this->assertStringContainsString('未开启用户', $response->body());
        }
        $center = new \KnotholeDisk\Http\User\CenterController($this->makeContext($this->makeRequest(), null, []));
        $this->assertSame(302, $center->handle()->status());
    }
}
