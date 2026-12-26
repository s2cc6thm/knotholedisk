<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\EpaySigner;
use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\Pay\CreateOrderController;
use KnotholeDisk\Http\Pay\DelaySubmitService;
use KnotholeDisk\Http\Pay\FileNotifyController;
use KnotholeDisk\Http\Pay\FilePaymentEntryService;
use KnotholeDisk\Http\Pay\FilePaymentNotifyService;
use KnotholeDisk\Http\Pay\Input\PaymentCreateOrderInput;
use KnotholeDisk\Http\Pay\Input\PaymentDelaySubmitInput;
use KnotholeDisk\Http\Pay\Input\PaymentFileCreateInput;
use KnotholeDisk\Http\Pay\Input\PaymentNotifyInput;
use KnotholeDisk\Http\Pay\NotifyController;
use KnotholeDisk\Http\Pay\PaymentCheckoutService;
use KnotholeDisk\Http\Pay\PaymentNotifyService;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;

final class PaymentDtoTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
        $_SERVER = [];
    }

    private function request(array $query = [], array $post = [], string $method = 'POST', array $server = []): Request
    {
        return new Request(
            $method,
            '/pay/create.php',
            '/pay/create.php',
            '',
            $query,
            $post,
            ['upload' => ['name' => 'a.txt', 'tmp_name' => '/tmp/a', 'error' => 0, 'size' => 3]],
            ['sid' => 's'],
            $server,
            new ArraySessionStore(),
            '127.0.0.1',
            'https://example.com/'
        );
    }

    private function context(Request $request, ?FakeConnection $db = null, array $conf = [], bool $user = true): ApplicationContext
    {
        return new ApplicationContext(
            $request,
            $db ?? new FakeConnection(),
            $conf,
            new FakeStorage(),
            new AuthContext(false, $user, $user ? 9 : 0, $user ? ['uid' => 9, 'username' => 'demo'] : null, ''),
            $request->session,
            'test-salt'
        );
    }

    public function testPaymentInputsNormalizeRequestValues(): void
    {
        $create = PaymentCreateOrderInput::fromRequest($this->request([], [
            'product_id' => '12',
            'payment_type' => 'wallet',
            'payment_method' => 'alipay',
            'csrf_token' => 'tok',
        ]));
        $this->assertSame(12, $create->productId);
        $this->assertSame('wallet', $create->paymentType);
        $this->assertSame('alipay', $create->paymentMethod);
        $this->assertSame('tok', $create->csrfToken);

        $delay = PaymentDelaySubmitInput::fromRequest($this->request([], ['order' => 'Q1']));
        $this->assertSame('Q1', $delay->orderNo);
        $this->assertSame(-1, $delay->captcha);

        $file = PaymentFileCreateInput::fromRequest($this->request([], ['hash' => 'h1', 'choice' => 'epay_alipay']));
        $this->assertSame('h1', $file->hash);
        $this->assertSame('epay_alipay', $file->choice);

        $notify = PaymentNotifyInput::fromRequest($this->request(
            ['out_trade_no' => 'Q1', 'money' => '9.90'],
            ['sign' => 'sig', 'pid' => '1001', 'trade_status' => 'TRADE_SUCCESS', 'trade_no' => 'T1', 'bad' => ['x']]
        ));
        $this->assertSame('Q1', $notify->outTradeNo);
        $this->assertSame('9.90', $notify->money);
        $this->assertSame('1001', $notify->pid);
        $this->assertSame('T1', $notify->tradeNo);
        $this->assertArrayNotHasKey('bad', $notify->params);
    }

    public function testPaymentCheckoutServiceRejectsUnavailableProduct(): void
    {
        $service = new PaymentCheckoutService(new FakeConnection(), [], 'https://site.example/');
        $unavailable = $service->handle(5, new PaymentCreateOrderInput(1, 'epay', 'alipay', ''));
        $this->assertSame(400, $unavailable->status());
        $this->assertStringContainsString('该商品已下架或所选支付方式已关闭', $unavailable->body());
    }

    public function testDelaySubmitServiceRejectsCsrfBadCaptchaAndPendingReview(): void
    {
        $session = new ArraySessionStore();
        $db = new FakeConnection();
        $db->rows['FROM kd_shop_order WHERE order_no=:order_no AND uid=:uid'] = [
            'id' => 9,
            'order_no' => 'Q1',
            'uid' => 5,
            'payment_type' => 'delay',
            'status' => 'pending_payment',
            'product_title' => '套餐',
            'amount' => '10.00',
        ];
        $service = new DelaySubmitService($db, [], $session, 'demo');
        $token = '';
        $session->set('delay_captcha', ['Q1' => ['expire' => time() + 600, 'answer' => 5, 'fails' => 0]]);
        $badCaptcha = $service->handle(5, new PaymentDelaySubmitInput('Q1', 4, $token));
        $this->assertSame(400, $badCaptcha->status());
        $this->assertStringContainsString('验证码错误', $badCaptcha->body());

        $session->set('delay_captcha', ['Q1' => ['expire' => time() + 600, 'answer' => 5, 'fails' => 0]]);
        $db->columnValue = static function (string $sql): int {
            return str_contains($sql, 'COUNT(*)') ? 1 : 0;
        };
        $pending = $service->handle(5, new PaymentDelaySubmitInput('Q1', 5, $token));
        $this->assertSame(409, $pending->status());
        $this->assertStringContainsString('已有待审核订单', $pending->body());
    }

    public function testFilePaymentEntryServiceRejectsCsrfAndUnknownFile(): void
    {
        $service = new FilePaymentEntryService(new FakeConnection(), [], 'https://site.example/', new ArraySessionStore());
        $token = '';
        $missing = $service->handle(5, true, new PaymentFileCreateInput('h1', 'wallet', $token));
        $this->assertSame(404, $missing->status());
        $this->assertStringContainsString('该文件不存在或无需付费解锁', $missing->body());
    }

    public function testPaymentNotifyServiceRejectsInvalidPidSignatureAndOrder(): void
    {
        $conf = ['shop_epay_pid' => '1001', 'shop_epay_key' => 'secret'];
        $service = new PaymentNotifyService(new FakeConnection(), $conf, 'https://site.example/');
        $wrongPid = $service->handle(new PaymentNotifyInput(['pid' => '9999'], 'Q1', 'sig', '9999', 'TRADE_SUCCESS', '10.00', 'T1'));
        $this->assertSame('fail', $wrongPid->body());

        $params = ['pid' => '1001', 'out_trade_no' => 'Q1', 'money' => '10.00', 'trade_status' => 'TRADE_SUCCESS'];
        $badSign = $service->handle(new PaymentNotifyInput($params, 'Q1', 'bad', '1001', 'TRADE_SUCCESS', '10.00', 'T1'));
        $this->assertSame('fail', $badSign->body());

        $sign = EpaySigner::sign($params, 'secret');
        $missingOrder = $service->handle(new PaymentNotifyInput($params, 'Q1', $sign, '1001', 'TRADE_SUCCESS', '10.00', 'T1'));
        $this->assertSame('fail', $missingOrder->body());
    }

    public function testFilePaymentNotifyServiceRejectsUnknownOrderAndBadSignature(): void
    {
        $conf = ['shop_epay_pid' => '1001', 'shop_epay_key' => 'secret'];
        $db = new FakeConnection();
        $service = new FilePaymentNotifyService($db, $conf, 'https://site.example/', new ArraySessionStore());
        $missing = $service->handle(new PaymentNotifyInput([], 'F1', 'sig', '1001', 'TRADE_SUCCESS', '10.00', 'T1'));
        $this->assertSame('fail', $missing->body());

        $db->rows['FROM kd_file_payment_order WHERE order_no=:no'] = [
            'id' => 3,
            'order_no' => 'F1',
            'payment_type' => 'epay',
            'status' => 'pending_payment',
            'amount' => '10.00',
        ];
        $params = ['pid' => '1001', 'out_trade_no' => 'F1', 'money' => '10.00', 'trade_status' => 'TRADE_SUCCESS'];
        $badSign = $service->handle(new PaymentNotifyInput($params, 'F1', 'bad', '1001', 'TRADE_SUCCESS', '10.00', 'T1'));
        $this->assertSame('fail', $badSign->body());
    }

    public function testPayControllersDelegateToTypedInputs(): void
    {
        $request = $this->request([], [
            'product_id' => '1',
            'payment_type' => 'epay',
            'payment_method' => 'alipay',
            'csrf_token' => 'valid-token',
        ], 'POST', ['HTTP_HOST' => 'example.com']);
        $request->session->set('csrf_token', 'valid-token');
        $controller = new CreateOrderController($this->context($request));
        $response = $controller->handle();
        $this->assertSame(400, $response->status());

        $notifyRequest = $this->request(['out_trade_no' => 'Q1', 'sign' => 'x'], []);
        $notify = new NotifyController($this->context($notifyRequest, null, ['shop_epay_pid' => '1001', 'shop_epay_key' => 'secret'], false));
        $this->assertSame('fail', $notify->handle()->body());

        $fileNotify = new FileNotifyController($this->context($notifyRequest, null, ['shop_epay_pid' => '1001', 'shop_epay_key' => 'secret'], false));
        $this->assertSame('fail', $fileNotify->handle()->body());
    }
}
