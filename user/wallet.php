<?php

declare(strict_types=1);

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\Request;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;
use RainbowDrive\User\UserWalletService;

$bootOptions = ['session' => true];
require __DIR__ . '/../bootstrap.php';

Auth::requireUser('login.php');
$conf = App::conf();
$uid = Auth::id();
$user = Auth::user() ?? [];
$service = new UserWalletService(App::db(), $conf);
$csrf = Security::csrfToken();
if (empty($_SESSION['withdraw_captcha'])) {
    $_SESSION['withdraw_captcha'] = strval(random_int(1000, 9999));
}
$flash = '';
if (Request::isPost()) {
    $expected = (string) ($_SESSION['withdraw_captcha'] ?? '');
    $flash = $service->applyWithdrawal(
        $uid,
        $_POST,
        $_FILES,
        (string) ($user['username'] ?? ''),
        $expected
    );
    $_SESSION['withdraw_captcha'] = strval(random_int(1000, 9999));
}
$data = $service->pageData(
    $uid,
    Request::int($_GET, 'ledger_page', 1),
    Request::int($_GET, 'withdraw_page', 1),
    $_GET
);
$data['title'] = '我的钱包 - ' . (string) ($conf['title'] ?? '');
$data['csrf'] = $csrf;
$data['flash'] = $flash;
$data['captcha'] = (string) ($_SESSION['withdraw_captcha'] ?? '');
$data['pageCss'] = ['wallet.css', 'user_center.css', 'user-pages/wallet.css'];
$data['pageJs'] = ['wallet.js'];
View::page('user/wallet', $data);
