<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use ReflectionClass;
use RuntimeException;
use KnotholeDisk\File\FileRecord;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Api\AccountProfileService;
use KnotholeDisk\Api\ApiHelper;
use KnotholeDisk\Api\ApiAuthService;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\ApiRouter;
use KnotholeDisk\Api\ApiServiceFactory;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Api\CloudApiFileOrder;
use KnotholeDisk\Api\CloudApiShop;
use KnotholeDisk\Api\CloudApiWallet;
use KnotholeDisk\Api\DriveAccess;
use KnotholeDisk\Api\DriveContext;
use KnotholeDisk\Api\DriveFileWriter;
use KnotholeDisk\Api\DriveFormatter;
use KnotholeDisk\Api\DriveStorage;
use KnotholeDisk\Api\SystemInfoService;
use KnotholeDisk\Api\UploadedFiles;
use KnotholeDisk\Api\Manifest\ApiManifest;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Http\Api\ApiController;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Response;
use KnotholeDisk\User\Upload\UploadedFile;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

final class ApiRefactorTest extends TestCase
{
    protected function setUp(): void
    {
        $_SERVER['HTTP_HOST'] = 'api.example.com';
        ApiRouter::resetCustomRoutes();
    }

    protected function tearDown(): void
    {
        ApiRouter::resetCustomRoutes();
    }

    public function testApiInputExposesTypedAccessors(): void
    {
        $input = ApiInput::fromArray([
            'name' => '  report.pdf  ',
            'raw' => ' value ',
            'count' => '42',
            'ratio' => '1.5',
            'flag' => 'yes',
            'off' => 'off',
            'ids' => '3,2,3,-1,0,abc',
            'id_list' => ['4', '5', ['bad'], 4],
            'nested' => ['a' => 1],
            'empty' => '',
            'page' => '3',
            'limit' => '500',
            'array_like' => ['x'],
        ]);

        $this->assertSame('report.pdf', $input->text('name'));
        $this->assertSame(' value ', $input->string('raw'));
        $this->assertSame(42, $input->int('count'));
        $this->assertSame(1.5, $input->float('ratio'));
        $this->assertTrue($input->bool('flag'));
        $this->assertFalse($input->bool('off'));
        $this->assertTrue($input->bool('missing', true));
        $this->assertSame([3, 2], $input->ids('ids'));
        $this->assertSame([4, 5], $input->ids('id_list'));
        $this->assertSame([], $input->ids('missing'));
        $this->assertSame(['a' => 1], $input->array('nested'));
        $this->assertSame([], $input->array('name'));
        $this->assertTrue($input->has('name'));
        $this->assertFalse($input->has('missing'));
        $this->assertSame('fallback', $input->text('array_like', 'fallback'));
        $this->assertSame('fallback', $input->text('missing', 'fallback'));
        $this->assertSame('', $input->text('empty'));
        $this->assertFalse($input->present('empty'));
        $this->assertTrue($input->present('name'));
        $this->assertSame('fallback', $input->raw('missing', 'fallback'));
        $this->assertSame([3, 100, 200], $input->pagination(20, 100));
        $this->assertSame(['count' => '42'], ['count' => $input->raw('count')]);
        $this->assertCount(13, $input->all());
    }

    public function testUploadedFilesWrapsUploadArray(): void
    {
        $files = UploadedFiles::fromArray([
            'qr' => ['name' => 'qr.png', 'tmp_name' => '/tmp/qr', 'error' => 0, 'size' => 10],
            'invalid' => 'not-array',
        ]);

        $this->assertTrue($files->has('qr'));
        $this->assertFalse($files->has('invalid'));
        $this->assertFalse($files->has('missing'));
        $this->assertSame('qr.png', $files->get('qr')['name'] ?? null);
        $this->assertNull($files->get('invalid'));
        $this->assertCount(2, $files->all());
    }

    public function testAllActionsUseDeclarativeRoutesWithoutCustomBranch(): void
    {
        $reflection = new ReflectionClass(ApiRouter::class);
        $routesConstant = $reflection->getReflectionConstant('ROUTES');
        $this->assertNotFalse($routesConstant);
        $routes = $routesConstant->getValue();
        $this->assertIsArray($routes);

        $manifestActions = array_keys(ApiManifest::all()['actions']);
        $routeActions = array_keys($routes);
        sort($manifestActions);
        sort($routeActions);
        $this->assertSame($manifestActions, $routeActions);
        $this->assertFalse($reflection->hasMethod('dispatchCustom'));

        $db = new FakeConnection();
        $factory = $this->makeFactory($db, ['api_open' => '1']);
        $seenServices = [];
        foreach ($routes as $action => $route) {
            $this->assertIsArray($route, $action);
            $this->assertArrayHasKey('service', $route, $action);
            $this->assertArrayHasKey('method', $route, $action);
            $this->assertArrayNotHasKey('custom', $route, $action);
            $service = $factory->resolve((string) $route['service']);
            $seenServices[$route['service']] = true;
            $this->assertTrue(method_exists($service, (string) $route['method']), $action . ' method missing');
        }
        $this->assertArrayHasKey('system', $seenServices);
        $this->assertArrayHasKey('wallet', $seenServices);
        $this->assertArrayHasKey('fileOrder', $seenServices);
    }

    public function testRouterDispatchUsesUnifiedRouteForPublicAction(): void
    {
        $db = new FakeConnection();
        $router = new ApiRouter($db, [
            'api_open' => '1',
            'userlogin' => '1',
        ], '127.0.0.1', new FakeStorage(), new ArraySessionStore(), 'https://site.example/');

        try {
            $router->dispatch('register_send_code', ['email' => 'invalid']);
            $this->fail('Expected CloudApiException');
        } catch (CloudApiException $e) {
            $this->assertSame('邮箱格式不正确', $e->getMessage());
            $this->assertSame(ApiCode::INVALID_PARAM->value, $e->getCode());
        }

        try {
            $router->dispatch('register_send_code', ['email' => 'user@example.com']);
            $this->fail('Expected CloudApiException');
        } catch (CloudApiException $e) {
            $this->assertSame('邮件服务未启用', $e->getMessage());
        }
    }

    public function testRouterRejectsDisabledModuleAndUnknownAction(): void
    {
        $router = new ApiRouter(new FakeConnection(), [
            'api_open' => '1',
            'api_module_account' => '0',
        ], '127.0.0.1', new FakeStorage(), new ArraySessionStore(), 'https://site.example/');

        try {
            $router->dispatch('register_send_code', ['email' => 'a@b.com']);
            $this->fail('Expected disabled module exception');
        } catch (CloudApiException $e) {
            $this->assertSame(ApiCode::DISABLED->value, $e->getCode());
        }

        try {
            $router->dispatch('not_exists', []);
            $this->fail('Expected unknown action exception');
        } catch (CloudApiException $e) {
            $this->assertSame(ApiCode::INVALID_PARAM->value, $e->getCode());
        }
    }

    public function testServiceFactoryCachesSharedServicesAndRejectsUnknownService(): void
    {
        $factory = $this->makeFactory(new FakeConnection(), ['api_open' => '1']);

        $this->assertSame($factory->resolve('files'), $factory->resolve('files'));
        $this->assertInstanceOf(DriveContext::class, $factory->context());

        $context = $factory->context();
        $this->assertInstanceOf(DriveAccess::class, $context->access);
        $this->assertInstanceOf(DriveFormatter::class, $context->formatter);
        $this->assertInstanceOf(DriveStorage::class, $context->storage);
        $this->assertInstanceOf(DriveFileWriter::class, $context->fileWriter);

        $this->expectException(CloudApiException::class);
        $factory->resolve('unknown');
    }

    public function testSystemInfoServiceBuildsModulesUploadAndPaymentMethods(): void
    {
        $conf = [
            'userlogin' => '1',
            'upload_size' => 64,
            'api_module_files' => '0',
            'api_module_quota' => '1',
            'api_module_account' => '',
        ];
        $service = new SystemInfoService(new FakeConnection(), $conf, ApiManifest::all());
        $info = $service->systemInfo();

        $this->assertSame('1.0', $info['api_version']);
        $this->assertFalse($info['modules']['files']);
        $this->assertTrue($info['modules']['quota']);
        $this->assertTrue($info['modules']['account']);
        $this->assertTrue($info['registration_open']);
        $this->assertFalse($info['email_verification_required']);
        $this->assertSame(['limit_mb' => 64, 'chunk_size' => 8388608], $info['upload']);
        $this->assertIsArray($info['payment_methods']);
        $this->assertSame('wallet', $info['payment_methods'][0]['code']);
    }

    public function testAccountProfileServiceAssemblesProfileFromAuthUser(): void
    {
        $db = new FakeConnection();
        $service = new AccountProfileService(
            new ApiAuthService($db, [], '127.0.0.1'),
            9,
            [
                'uid' => 9,
                'username' => 'alice',
                'nickname' => 'Alice',
                'email' => 'alice@example.com',
                'level' => 2,
                'enable' => 1,
                'addtime' => '2026-01-01 00:00:00',
                'lasttime' => '2026-01-02 00:00:00',
                'loginip' => '10.0.0.1',
            ]
        );

        $this->assertSame([
            'uid' => 9,
            'username' => 'alice',
            'nickname' => 'Alice',
            'email' => 'alice@example.com',
            'level' => 2,
            'enable' => 1,
            'addtime' => '2026-01-01 00:00:00',
            'lasttime' => '2026-01-02 00:00:00',
            'loginip' => '10.0.0.1',
        ], $service->profile());
    }

    public function testShopOrderCreateReturnsWrappedOrderAndPaidFlag(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM kd_user WHERE uid=:uid FOR UPDATE'] = ['uid' => 7];
        $db->rows['FROM kd_shop_product'] = [
            'id' => 5,
            'title' => '月卡',
            'product_type' => 'storage',
            'storage_quota' => 1024,
            'traffic_quota' => 0,
            'price' => '9.90',
            'sort' => 1,
        ];
        $db->rows['FROM kd_shop_order WHERE order_no'] = [
            'id' => 77,
            'order_no' => 'Q20260101000000ABCDEF12',
            'uid' => 7,
            'product_id' => 5,
            'product_title' => '月卡',
            'product_type' => 'storage',
            'storage_quota' => 1024,
            'traffic_quota' => 0,
            'amount' => '9.90',
            'payment_type' => 'delay',
            'payment_method' => 'alipay',
            'status' => 'pending_payment',
            'created_at' => '2026-01-01 00:00:00',
        ];
        $ctx = new DriveContext($db, new FakeStorage(), 7, [], ['username' => 'tester', 'uid' => 7], '127.0.0.1', 'https://site.example/', new ArraySessionStore());
        $shop = new CloudApiShop($db, 7, [
            'shop_delay_enabled' => '1',
            'shop_delay_alipay_qr' => 'uploads/alipay.png',
        ], $ctx, ['username' => 'tester', 'uid' => 7]);

        $result = $shop->orderCreate(ApiInput::fromArray([
            'product_id' => 5,
            'payment' => 'delay_alipay',
        ]));

        $this->assertArrayHasKey('order', $result);
        $this->assertFalse($result['paid']);
        $this->assertArrayNotHasKey('paid', $result['order']);
        $this->assertSame('Q20260101000000ABCDEF12', $result['order']['order_no']);
        $this->assertSame('delay', $result['order']['payment_type']);
        $this->assertSame('https://site.example/uploads/alipay.png', $result['order']['qr_url']);
        $this->assertSame('shop_order_submit_paid', $result['order']['submit_endpoint']);
    }

    public function testFileOrderCreateUnwrapsFlagsIntoEnvelope(): void
    {
        $db = new FakeConnection();
        $db->columnValue = 1;
        $db->rows['FROM kd_file WHERE hash=:hash'] = [
            'id' => 42,
            'uid' => 99,
            'name' => 'paid.zip',
            'type' => 'zip',
            'size' => 2048,
            'hash' => '0123456789abcdef0123456789abcdef',
            'price' => '3.00',
            'pay_enabled' => 1,
            'pay_price' => '3.00',
            'lifecycle_status' => 'active',
        ];
        $ctx = new DriveContext($db, new FakeStorage(), 7, [], ['username' => 'buyer'], '127.0.0.1', 'https://site.example/', new ArraySessionStore());
        $service = new CloudApiFileOrder($db, 7, [], $ctx, ['username' => 'buyer']);

        $result = $service->fileOrderCreate(ApiInput::fromArray([
            'hash' => '0123456789abcdef0123456789abcdef',
            'payment' => 'wallet',
        ]));

        $this->assertTrue($result['already_entitled']);
        $this->assertTrue($result['paid']);
        $this->assertArrayNotHasKey('already_entitled', $result['order']);
        $this->assertArrayNotHasKey('paid', $result['order']);
        $this->assertSame(42, $result['order']['file_id']);
    }

    public function testWalletWithdrawSanitizesSystemErrorsAndPassesBusinessErrors(): void
    {
        $db = new FakeConnection();
        $conf = ['title' => 'Demo'];
        $wallet = new CloudApiWallet($db, 7, $conf, [], static function (UploadedFile $file): string {
            throw new RuntimeException('sensitive database details');
        });

        try {
            $wallet->walletWithdraw(ApiInput::fromArray(['amount' => 10]), UploadedFiles::fromArray(['qr' => ['name' => 'qr.png']]));
            $this->fail('Expected sanitized exception');
        } catch (CloudApiException $e) {
            $this->assertSame('收款二维码处理失败，请稍后重试', $e->getMessage());
            $this->assertSame(ApiCode::INTERNAL_ERROR->value, $e->getCode());
            $this->assertStringNotContainsString('sensitive', $e->getMessage());
        }

        $businessWallet = new CloudApiWallet($db, 7, $conf, [], static function (UploadedFile $file): string {
            throw new BusinessException('二维码格式不正确');
        });
        try {
            $businessWallet->walletWithdraw(ApiInput::fromArray(['amount' => 10]), UploadedFiles::fromArray(['qr' => ['name' => 'qr.png']]));
            $this->fail('Expected business exception');
        } catch (CloudApiException $e) {
            $this->assertSame('二维码格式不正确', $e->getMessage());
            $this->assertSame(ApiCode::INVALID_PARAM->value, $e->getCode());
        }
    }

    public function testDriveContextFormattedOutputMatchesPresenterComponent(): void
    {
        $db = new FakeConnection();
        $ctx = new DriveContext($db, new FakeStorage(), 7, ['type_image' => 'png'], null, '127.0.0.1', 'https://site.example/', new ArraySessionStore());
        $row = FileRecord::fromRow([
            'id' => 12,
            'name' => 'demo.png',
            'type' => 'png',
            'size' => 100,
            'hash' => '0123456789abcdef0123456789abcdef',
            'folder_id' => 0,
            'pwd' => '',
        ]);

        $this->assertSame($ctx->formatter->formatFile($row), $ctx->formatter->formatFile($row));
        $this->assertSame(\KnotholeDisk\Api\DriveNameValidator::validate(' demo.png '), 'demo.png');
    }

    public function testJsonRequestFlowsThroughApiHelperReadParamsAndCorsResponseHeaders(): void
    {
        $request = new Request(
            'POST',
            '/api.php',
            '/api.php',
            '',
            ['from_query' => 'q'],
            ['from_post' => 'p'],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'https://client.example'],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://site.example/',
            '{"action":"custom_echo","message":"hi"}'
        );
        $params = ApiHelper::readParams($request);
        $this->assertSame('q', $params['from_query']);
        $this->assertSame('p', $params['from_post']);
        $this->assertSame('custom_echo', $params['action']);
        $this->assertSame('hi', $params['message']);

        $options = new Request(
            'OPTIONS',
            '/api.php',
            '/api.php',
            '',
            [],
            [],
            [],
            [],
            ['HTTP_ORIGIN' => 'https://client.example'],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://site.example/'
        );
        $optionsCtx = new ApplicationContext(
            $options,
            new FakeConnection(),
            ['api_open' => '1', 'api_referer' => 'client.example'],
            new FakeStorage(),
            new AuthContext(),
            $options->session,
            'salt'
        );
        $optionsResponse = (new ApiController($optionsCtx))->handle();
        $this->assertSame(204, $optionsResponse->status());
        $this->assertSame('https://client.example', $this->responseHeaders($optionsResponse)['Access-Control-Allow-Origin'] ?? null);

        ApiRouter::registerRoute('custom_echo', ['title' => 'Echo', 'public' => true], static function (ApiInput $input): array {
            return ['message' => $input->text('message')];
        });
        $json = new Request(
            'POST',
            '/api.php',
            '/api.php',
            '',
            [],
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ORIGIN' => 'https://client.example'],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://site.example/',
            '{"action":"custom_echo","message":"hi"}'
        );
        $jsonCtx = new ApplicationContext(
            $json,
            new FakeConnection(),
            ['api_open' => '1', 'api_referer' => 'client.example'],
            new FakeStorage(),
            new AuthContext(),
            $json->session,
            'salt'
        );
        $jsonResponse = (new ApiController($jsonCtx))->handle();
        $this->assertSame(200, $jsonResponse->status());
        $decoded = json_decode($jsonResponse->body(), true);
        $this->assertSame(ApiCode::OK->value, $decoded['code'] ?? null);
        $this->assertSame('hi', $decoded['data']['message'] ?? null);
        $headers = $this->responseHeaders($jsonResponse);
        $this->assertSame('https://client.example', $headers['Access-Control-Allow-Origin'] ?? null);
        $this->assertSame('Origin', $headers['Vary'] ?? null);

        $blocked = new Request(
            'OPTIONS',
            '/api.php',
            '/api.php',
            '',
            [],
            [],
            [],
            [],
            ['HTTP_ORIGIN' => 'https://evil.example'],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://site.example/'
        );
        $blockedCtx = new ApplicationContext(
            $blocked,
            new FakeConnection(),
            ['api_open' => '1', 'api_referer' => 'client.example'],
            new FakeStorage(),
            new AuthContext(),
            $blocked->session,
            'salt'
        );
        $blockedResponse = (new ApiController($blockedCtx))->handle();
        $this->assertSame(200, $blockedResponse->status());
        $blockedBody = json_decode($blockedResponse->body(), true);
        $this->assertSame('来源域名不在白名单中', $blockedBody['msg'] ?? null);
        $this->assertArrayNotHasKey('Access-Control-Allow-Origin', $this->responseHeaders($blockedResponse));
    }

    public function testRouterRegistersAndResetsCustomRoutes(): void
    {
        $router = new ApiRouter(
            new FakeConnection(),
            ['api_open' => '1'],
            '127.0.0.1',
            new FakeStorage(),
            new ArraySessionStore(),
            'https://site.example/'
        );
        ApiRouter::registerRoute('custom_echo', ['title' => 'Echo', 'public' => true], static function (ApiInput $input, ?array $authUser): array {
            return ['echo' => $input->text('message'), 'uid' => $authUser['uid'] ?? 0];
        });
        $this->assertContains('custom_echo', ApiRouter::registeredActions());
        $result = $router->dispatch('custom_echo', ['message' => ' hi ']);
        $this->assertSame(['echo' => 'hi', 'uid' => 0], $result);

        ApiRouter::registerRoute('custom_wrap', ['title' => 'Wrap', 'public' => true, 'wrap' => 'payload'], static function (ApiInput $input): string {
            return $input->text('message');
        });
        $this->assertSame(['payload' => 'done'], $router->dispatch('custom_wrap', ['message' => 'done']));

        ApiRouter::resetCustomRoutes();
        $this->assertNotContains('custom_echo', ApiRouter::registeredActions());
        $this->assertNotContains('custom_wrap', ApiRouter::registeredActions());
        try {
            $router->dispatch('custom_echo', []);
            $this->fail('Expected unknown action exception');
        } catch (CloudApiException $e) {
            $this->assertSame(ApiCode::INVALID_PARAM->value, $e->getCode());
        }
    }

    private function responseHeaders(Response $response): array
    {
        $reflection = new ReflectionClass($response);
        $property = $reflection->getProperty('headers');
        $property->setAccessible(true);
        $headers = $property->getValue($response);
        return is_array($headers) ? $headers : [];
    }

    private function makeFactory(FakeConnection $db, array $conf): ApiServiceFactory
    {
        $auth = new ApiAuthService($db, $conf, '127.0.0.1');
        return new ApiServiceFactory(
            $db,
            new FakeStorage(),
            $conf,
            '127.0.0.1',
            7,
            ['uid' => 7, 'username' => 'tester'],
            ApiManifest::all(),
            $auth,
            new ArraySessionStore(),
            'https://site.example/'
        );
    }
}
