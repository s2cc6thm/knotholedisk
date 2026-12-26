<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Admin\AdminOrderPresenter;
use KnotholeDisk\Support\View;

final class AdminOrderPresenterTest extends TestCase
{
    private function scriptTag(string $content): string
    {
        return '<scr' . 'ipt>' . $content . '</scr' . 'ipt>';
    }

    public function testOrderFiltersRowLabelsAndActions(): void
    {
        $presenter = new AdminOrderPresenter();
        $view = $presenter->presentOrders('pending_review', [
            [
                'id' => 12,
                'order_no' => 'S-12',
                'created_at' => '2026-12-25 10:00:00',
                'username' => 'alice',
                'product_title' => '100G 套餐',
                'amount' => '12.5',
                'payment_type' => 'delay',
                'payment_method' => 'alipay',
                'status' => 'pending_review',
                'reject_reason' => '金额不符',
            ],
            [
                'id' => 13,
                'order_no' => 'S-13',
                'created_at' => '2026-12-25 11:00:00',
                'username' => 'bob',
                'product_title' => '1T 套餐',
                'amount' => 20,
                'payment_type' => 'epay',
                'payment_method' => 'wxpay',
                'status' => 'paid',
                'reject_reason' => '',
            ],
        ]);

        $this->assertSame(
            ['全部', '待审核', '待支付', '已完成', '未通过', '已取消'],
            $this->filterLabels($view['filters'])
        );
        $this->assertSame(
            ['orders.php', '?status=pending_review', '?status=pending_payment', '?status=paid', '?status=rejected', '?status=cancelled'],
            $this->filterHrefs($view['filters'])
        );
        $this->assertFalse($view['filters'][0]['active']);
        $this->assertTrue($view['filters'][1]['active']);
        $this->assertFalse($view['filters'][2]['active']);

        $first = $view['rows'][0];
        $this->assertSame(12, $first['id']);
        $this->assertSame('S-12', $first['orderNo']);
        $this->assertSame('2026-12-25 10:00:00', $first['createdAt']);
        $this->assertSame('alice', $first['username']);
        $this->assertSame('100G 套餐', $first['productTitle']);
        $this->assertSame('12.50', $first['amountText']);
        $this->assertSame('人工审核', $first['paymentTypeLabel']);
        $this->assertSame('支付宝', $first['paymentMethodLabel']);
        $this->assertSame('pending_review', $first['statusKey']);
        $this->assertSame('待审核', $first['statusLabel']);
        $this->assertSame('金额不符', $first['rejectReason']);
        $this->assertNotNull($first['actions']);
        $this->assertSame(12, $first['actions']['id']);
        $this->assertSame('approve', $first['actions']['approveAction']);
        $this->assertSame('通过并发放', $first['actions']['approveLabel']);
        $this->assertNull($first['actions']['approveFormConfirm']);
        $this->assertSame('确认已收款并发放配额？', $first['actions']['approveButtonConfirm']);
        $this->assertFalse($first['actions']['approveActionOnButton']);
        $this->assertSame('reject', $first['actions']['rejectAction']);
        $this->assertSame('不通过', $first['actions']['rejectLabel']);
        $this->assertSame('不通过订单', $first['actions']['rejectTitle']);
        $this->assertSame('请填写不通过原因', $first['actions']['rejectPlaceholder']);
        $this->assertSame('提交后订单将标记为未通过，用户可重新下单。', $first['actions']['rejectTip']);
        $this->assertSame('确认不通过', $first['actions']['rejectConfirm']);

        $second = $view['rows'][1];
        $this->assertSame('20.00', $second['amountText']);
        $this->assertSame('易支付', $second['paymentTypeLabel']);
        $this->assertSame('微信支付', $second['paymentMethodLabel']);
        $this->assertSame('已完成', $second['statusLabel']);
        $this->assertNull($second['rejectReason']);
        $this->assertNull($second['actions']);

        $all = $presenter->presentOrders('', []);
        $this->assertTrue($all['filters'][0]['active']);
        $this->assertSame([], $all['rows']);
    }

    public function testFileOrderFiltersRowsFallbacksAndActions(): void
    {
        $presenter = new AdminOrderPresenter();
        $view = $presenter->presentFileOrders('', [
            [
                'id' => 21,
                'order_no' => 'F-21',
                'created_at' => '2026-12-25 12:00:00',
                'name' => '',
                'nickname' => '',
                'username' => '',
                'email' => '',
                'amount' => '9.9',
                'payment_type' => 'delay',
                'payment_method' => 'alipay',
                'status' => 'pending_review',
                'reject_reason' => '凭证模糊',
                'reviewed_by' => 'admin',
                'reviewed_at' => '2026-12-25 12:30:00',
            ],
            [
                'id' => 22,
                'order_no' => 'F-22',
                'created_at' => '2026-12-25 13:00:00',
                'name' => '资料.pdf',
                'nickname' => '小明',
                'username' => 'xiaoming',
                'email' => 'xm@example.com',
                'amount' => 15,
                'payment_type' => 'epay',
                'payment_method' => 'wxpay',
                'status' => 'pending_review',
                'reject_reason' => '',
                'reviewed_by' => '',
                'reviewed_at' => '',
            ],
            [
                'id' => 23,
                'order_no' => 'F-23',
                'created_at' => '2026-12-25 14:00:00',
                'name' => '作品.zip',
                'nickname' => '',
                'username' => 'bob',
                'email' => '',
                'amount' => '0',
                'payment_type' => 'delay',
                'payment_method' => '',
                'status' => 'paid',
                'reject_reason' => '',
                'reviewed_by' => 'admin',
                'reviewed_at' => '',
            ],
        ]);

        $this->assertSame(
            ['全部', '等待支付', '待人工审核', '已完成', '未通过', '已取消'],
            $this->filterLabels($view['filters'])
        );
        $this->assertSame(
            ['file_orders.php', '?status=pending_payment', '?status=pending_review', '?status=paid', '?status=rejected', '?status=cancelled'],
            $this->filterHrefs($view['filters'])
        );
        $this->assertTrue($view['filters'][0]['active']);

        $first = $view['rows'][0];
        $this->assertSame('F-21', $first['orderNo']);
        $this->assertSame('文件已删除', $first['fileName']);
        $this->assertSame('访客', $first['buyerDisplayName']);
        $this->assertNull($first['email']);
        $this->assertSame('9.90', $first['amountText']);
        $this->assertSame('人工审核 / 支付宝', $first['paymentLabel']);
        $this->assertSame('pending_review', $first['statusKey']);
        $this->assertSame('待审核', $first['statusLabel']);
        $this->assertSame('凭证模糊', $first['rejectReason']);
        $this->assertSame('admin · 2026-12-25 12:30:00', $first['reviewerText']);
        $this->assertNotNull($first['actions']);
        $this->assertSame(21, $first['actions']['id']);
        $this->assertSame('approve', $first['actions']['approveAction']);
        $this->assertSame('通过并解锁', $first['actions']['approveLabel']);
        $this->assertSame('确认已收款并为买家解锁文件？', $first['actions']['approveFormConfirm']);
        $this->assertNull($first['actions']['approveButtonConfirm']);
        $this->assertTrue($first['actions']['approveActionOnButton']);
        $this->assertSame('reject', $first['actions']['rejectAction']);
        $this->assertSame('打回', $first['actions']['rejectLabel']);
        $this->assertSame('打回付费文件订单', $first['actions']['rejectTitle']);
        $this->assertSame('请填写不通过原因，提交后会通知买家', $first['actions']['rejectPlaceholder']);
        $this->assertSame('提交后订单将标记为未通过，并通过站内信和邮箱通知买家。', $first['actions']['rejectTip']);
        $this->assertSame('确认打回', $first['actions']['rejectConfirm']);

        $second = $view['rows'][1];
        $this->assertSame('资料.pdf', $second['fileName']);
        $this->assertSame('小明', $second['buyerDisplayName']);
        $this->assertSame('xm@example.com', $second['email']);
        $this->assertSame('15.00', $second['amountText']);
        $this->assertSame('易支付 / 微信支付', $second['paymentLabel']);
        $this->assertNull($second['rejectReason']);
        $this->assertNull($second['reviewerText']);
        $this->assertNull($second['actions']);

        $third = $view['rows'][2];
        $this->assertSame('bob', $third['buyerDisplayName']);
        $this->assertNull($third['email']);
        $this->assertSame('0.00', $third['amountText']);
        $this->assertSame('人工审核', $third['paymentLabel']);
        $this->assertSame('已完成', $third['statusLabel']);
        $this->assertSame('admin · ', $third['reviewerText']);
        $this->assertNull($third['actions']);
    }

    public function testWithdrawalFiltersRowsAndActions(): void
    {
        $presenter = new AdminOrderPresenter();
        $view = $presenter->presentWithdrawals('pending_review', [
            [
                'id' => 9,
                'nickname' => '',
                'username' => 'bob',
                'email' => 'bob@example.com',
                'amount' => '7',
                'status' => 'pending_review',
                'reject_reason' => '',
                'reviewed_by' => '',
                'reviewed_at' => '',
                'created_at' => '2026-12-25 09:00:00',
            ],
            [
                'id' => 10,
                'nickname' => '小美',
                'username' => 'mei',
                'email' => '',
                'amount' => 3.5,
                'status' => 'paid',
                'reject_reason' => '',
                'reviewed_by' => 'admin',
                'reviewed_at' => '2026-12-25 10:00:00',
                'created_at' => '2026-12-25 09:30:00',
            ],
            [
                'id' => 11,
                'nickname' => '',
                'username' => '',
                'email' => '',
                'amount' => 0,
                'status' => 'rejected',
                'reject_reason' => '账号异常',
                'reviewed_by' => 'admin',
                'reviewed_at' => '2026-12-25 11:00:00',
                'created_at' => '2026-12-25 10:30:00',
            ],
        ]);

        $this->assertSame(['全部', '审核中', '已通过', '已打回'], $this->filterLabels($view['filters']));
        $this->assertSame(
            ['withdrawals.php', '?status=pending_review', '?status=paid', '?status=rejected'],
            $this->filterHrefs($view['filters'])
        );
        $this->assertFalse($view['filters'][0]['active']);
        $this->assertTrue($view['filters'][1]['active']);

        $first = $view['rows'][0];
        $this->assertSame(9, $first['id']);
        $this->assertSame('bob', $first['userDisplayName']);
        $this->assertSame('bob', $first['username']);
        $this->assertSame('bob@example.com', $first['email']);
        $this->assertSame('7.00', $first['amountText']);
        $this->assertSame('withdrawals.php?qr=9', $first['qrUrl']);
        $this->assertSame('pending_review', $first['statusKey']);
        $this->assertSame('审核中', $first['statusLabel']);
        $this->assertNull($first['rejectReason']);
        $this->assertNull($first['reviewerText']);
        $this->assertSame('2026-12-25 09:00:00', $first['createdAt']);
        $this->assertNotNull($first['actions']);
        $this->assertSame(9, $first['actions']['id']);
        $this->assertSame('approve', $first['actions']['approveAction']);
        $this->assertSame('通过', $first['actions']['approveLabel']);
        $this->assertSame('确认已向用户付款并标记为已通过？', $first['actions']['approveFormConfirm']);
        $this->assertNull($first['actions']['approveButtonConfirm']);
        $this->assertTrue($first['actions']['approveActionOnButton']);
        $this->assertSame('reject', $first['actions']['rejectAction']);
        $this->assertSame('打回', $first['actions']['rejectLabel']);
        $this->assertSame('打回提现申请', $first['actions']['rejectTitle']);
        $this->assertSame('请填写打回原因，金额将退回钱包并通知用户', $first['actions']['rejectPlaceholder']);
        $this->assertSame('打回后申请金额将自动退回用户钱包，并通过站内信和邮箱通知用户。', $first['actions']['rejectTip']);
        $this->assertSame('确认打回', $first['actions']['rejectConfirm']);

        $second = $view['rows'][1];
        $this->assertSame('小美', $second['userDisplayName']);
        $this->assertSame('mei', $second['username']);
        $this->assertNull($second['email']);
        $this->assertSame('3.50', $second['amountText']);
        $this->assertSame('withdrawals.php?qr=10', $second['qrUrl']);
        $this->assertSame('已通过', $second['statusLabel']);
        $this->assertSame('admin · 2026-12-25 10:00:00', $second['reviewerText']);
        $this->assertNull($second['actions']);

        $third = $view['rows'][2];
        $this->assertSame('未知用户', $third['userDisplayName']);
        $this->assertSame('', $third['username']);
        $this->assertNull($third['email']);
        $this->assertSame('0.00', $third['amountText']);
        $this->assertSame('已打回', $third['statusLabel']);
        $this->assertSame('账号异常', $third['rejectReason']);
        $this->assertSame('admin · 2026-12-25 11:00:00', $third['reviewerText']);
        $this->assertNull($third['actions']);
    }

    public function testTemplatesEscapeSensitiveOutputAndKeepReviewForms(): void
    {
        $presenter = new AdminOrderPresenter();

        $orders = $presenter->presentOrders('', [[
            'id' => 31,
            'order_no' => $this->scriptTag('order'),
            'created_at' => '2026-12-25 08:00:00',
            'username' => '<img src=x onerror=alert(1)>',
            'product_title' => '<b>商品</b>',
            'amount' => '1',
            'payment_type' => 'delay',
            'payment_method' => 'alipay',
            'status' => 'pending_review',
            'reject_reason' => '<svg onload=alert(2)>',
        ]]);
        $ordersHtml = View::capture('admin/pages/orders', [
            'flash' => $this->scriptTag('flash'),
            'csrf' => 'orders-csrf',
            'filters' => $orders['filters'],
            'list' => $orders['rows'],
        ]);
        $this->assertStringContainsString('&lt;script&gt;order&lt;/script&gt;', $ordersHtml);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $ordersHtml);
        $this->assertStringContainsString('&lt;b&gt;商品&lt;/b&gt;', $ordersHtml);
        $this->assertStringContainsString('&lt;svg onload=alert(2)&gt;', $ordersHtml);
        $this->assertStringContainsString('&lt;script&gt;flash&lt;/script&gt;', $ordersHtml);
        $this->assertStringNotContainsString($this->scriptTag('order'), $ordersHtml);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $ordersHtml);
        $this->assertStringNotContainsString('<svg onload=alert(2)>', $ordersHtml);
        $this->assertStringContainsString('name="csrf_token" value="orders-csrf"', $ordersHtml);
        $this->assertStringContainsString('name="action" value="approve"', $ordersHtml);
        $this->assertStringContainsString('name="action" value="reject"', $ordersHtml);
        $this->assertStringContainsString('name="id" value="31"', $ordersHtml);
        $this->assertStringContainsString('name="reason" value=""', $ordersHtml);
        $this->assertStringContainsString('class="btn btn-xs btn-danger js-admin-reject"', $ordersHtml);

        $files = $presenter->presentFileOrders('', [[
            'id' => 32,
            'order_no' => 'F-32',
            'created_at' => '2026-12-25 08:00:00',
            'name' => $this->scriptTag('file'),
            'nickname' => $this->scriptTag('nick'),
            'username' => 'file-user',
            'email' => $this->scriptTag('mail'),
            'amount' => '1',
            'payment_type' => 'delay',
            'payment_method' => 'alipay',
            'status' => 'pending_review',
            'reject_reason' => $this->scriptTag('reason'),
            'reviewed_by' => $this->scriptTag('reviewer'),
            'reviewed_at' => '2026-12-25 08:30:00',
        ]]);
        $filesHtml = View::capture('admin/pages/file_orders', [
            'flash' => '',
            'csrf' => 'files-csrf',
            'filters' => $files['filters'],
            'list' => $files['rows'],
        ]);
        $this->assertStringContainsString('&lt;script&gt;file&lt;/script&gt;', $filesHtml);
        $this->assertStringContainsString('&lt;script&gt;nick&lt;/script&gt;', $filesHtml);
        $this->assertStringContainsString('&lt;script&gt;mail&lt;/script&gt;', $filesHtml);
        $this->assertStringContainsString('&lt;script&gt;reason&lt;/script&gt;', $filesHtml);
        $this->assertStringContainsString('&lt;script&gt;reviewer&lt;/script&gt; · 2026-12-25 08:30:00', $filesHtml);
        $this->assertStringNotContainsString($this->scriptTag('file'), $filesHtml);
        $this->assertStringNotContainsString($this->scriptTag('nick'), $filesHtml);
        $this->assertStringNotContainsString($this->scriptTag('mail'), $filesHtml);
        $this->assertStringContainsString('name="csrf_token" value="files-csrf"', $filesHtml);
        $this->assertStringContainsString('name="action" value="approve"', $filesHtml);
        $this->assertStringContainsString('name="action" value="reject"', $filesHtml);
        $this->assertStringContainsString('name="id" value="32"', $filesHtml);
        $this->assertStringContainsString('name="reason" value=""', $filesHtml);

        $withdrawals = $presenter->presentWithdrawals('', [[
            'id' => 33,
            'nickname' => $this->scriptTag('wn'),
            'username' => 'wuser',
            'email' => $this->scriptTag('wmail'),
            'amount' => 5,
            'status' => 'pending_review',
            'reject_reason' => $this->scriptTag('wreason'),
            'reviewed_by' => $this->scriptTag('wreviewer'),
            'reviewed_at' => '2026-12-25 09:00:00',
            'created_at' => '2026-12-25 08:00:00',
        ]]);
        $withdrawalsHtml = View::capture('admin/pages/withdrawals', [
            'flash' => '',
            'csrf' => 'withdrawals-csrf',
            'filters' => $withdrawals['filters'],
            'list' => $withdrawals['rows'],
        ]);
        $this->assertStringContainsString('&lt;script&gt;wn&lt;/script&gt;', $withdrawalsHtml);
        $this->assertStringContainsString('&lt;script&gt;wmail&lt;/script&gt;', $withdrawalsHtml);
        $this->assertStringContainsString('&lt;script&gt;wreason&lt;/script&gt;', $withdrawalsHtml);
        $this->assertStringContainsString('&lt;script&gt;wreviewer&lt;/script&gt; · 2026-12-25 09:00:00', $withdrawalsHtml);
        $this->assertStringNotContainsString($this->scriptTag('wn'), $withdrawalsHtml);
        $this->assertStringNotContainsString($this->scriptTag('wmail'), $withdrawalsHtml);
        $this->assertStringNotContainsString($this->scriptTag('wreason'), $withdrawalsHtml);
        $this->assertStringContainsString('href="withdrawals.php?qr=33"', $withdrawalsHtml);
        $this->assertStringContainsString('name="csrf_token" value="withdrawals-csrf"', $withdrawalsHtml);
        $this->assertStringContainsString('name="action" value="approve"', $withdrawalsHtml);
        $this->assertStringContainsString('name="action" value="reject"', $withdrawalsHtml);
        $this->assertStringContainsString('name="id" value="33"', $withdrawalsHtml);
        $this->assertStringContainsString('name="reason" value=""', $withdrawalsHtml);
    }

    private function filterLabels(array $filters): array
    {
        $labels = [];
        foreach ($filters as $filter) {
            $labels[] = (string) $filter['label'];
        }
        return $labels;
    }

    private function filterHrefs(array $filters): array
    {
        $hrefs = [];
        foreach ($filters as $filter) {
            $hrefs[] = (string) $filter['href'];
        }
        return $hrefs;
    }
}
