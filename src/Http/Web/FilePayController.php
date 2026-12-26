<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Billing\ShopFormatter;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class FilePayController extends Controller
{
    public function handle(): Response
    {
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $hash = $this->ctx->request->queryString('hash');
        $file = ($this->ctx->services()->file()->files())->findByHash($hash);
        if ($file === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在',
                'message' => '未找到需要解锁的付费文件，链接可能已失效。',
            ]);
        }

        $payments = $this->ctx->services()->file()->filePayment();
        if (!FilePaymentPolicy::isRequired($file) || $payments->hasAccess($file, $uid)) {
            return Response::redirect('../file.php?hash=' . rawurlencode($file->hash));
        }

        $shop = $this->ctx->services()->billing()->shopHelper();
        $labels = ShopFormatter::paymentLabels();
        $delay = [];
        if ((string) $shop->setting('delay_enabled') === '1') {
            foreach ($labels as $key => $label) {
                if ((string) $shop->setting('delay_' . $key . '_qr') !== '') {
                    $delay[$key] = $label;
                }
            }
        }
        $epay = (string) $shop->setting('epay_enabled') === '1'
            && (string) $shop->setting('epay_api') !== ''
            && (string) $shop->setting('epay_pid') !== ''
            && (string) $shop->setting('epay_key') !== '';
        $walletBalance = $isLoggedIn ? ($this->ctx->services()->billing()->wallet())->balance($uid) : 0.0;

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/file_pay', [
            'title' => '付费解锁文件 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['shop.css'],
            'file' => $file->toRow(),
            'labels' => $labels,
            'delay' => $delay,
            'epay' => $epay,
            'isLoggedIn' => $isLoggedIn,
            'walletBalance' => $walletBalance,
            'csrfToken' => $this->ctx->csrf()->token(),
        ]));
    }
}
