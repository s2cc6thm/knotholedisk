<?php
declare(strict_types=1);

$nosession = true;
$nosecu = true;
include __DIR__ . '/includes/common.php';
require_once __DIR__ . '/includes/api_lib.php';

$apiManifest = require __DIR__ . '/includes/api_manifest.php';

function cloud_api_respond(int $code, string $msg, $data = null): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
    }
    echo json_encode(['code' => $code, 'msg' => $msg, 'data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function cloud_api_success($data = null): void
{
    cloud_api_respond(0, 'ok', $data);
}

function cloud_api_error(int $code, string $msg): void
{
    cloud_api_respond($code, $msg, null);
}

function cloud_api_params(): array
{
    static $params = null;
    if (is_array($params)) return $params;
    $params = array_merge($_GET, $_POST);
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (strpos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) $params = array_merge($params, $decoded);
        }
    }
    return $params;
}

function cloud_api_allowed_hosts(array $conf): array
{
    $raw = trim((string)($conf['api_referer'] ?? ''));
    if ($raw === '') return [];
    $hosts = [];
    foreach (explode('|', $raw) as $entry) {
        $entry = trim($entry);
        if ($entry === '') continue;
        if (strpos($entry, '://') !== false) {
            $host = parse_url($entry, PHP_URL_HOST);
            if (is_string($host) && $host !== '') $entry = $host;
        }
        $entry = strtolower(rtrim($entry, '/'));
        if ($entry !== '') $hosts[$entry] = true;
    }
    return array_keys($hosts);
}

function cloud_api_request_host(?string $value): string
{
    if (!$value) return '';
    $host = parse_url($value, PHP_URL_HOST);
    return is_string($host) ? strtolower($host) : '';
}

function cloud_api_apply_cors(array $conf): void
{
    $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $referer = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    $allowed = cloud_api_allowed_hosts($conf);
    if ($origin !== '') {
        $host = cloud_api_request_host($origin);
        if ($allowed && !in_array($host, $allowed, true)) {
            cloud_api_error(-1, '来源域名不在白名单中');
        }
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Max-Age: 86400');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    } elseif ($referer !== '' && $allowed) {
        $host = cloud_api_request_host($referer);
        if (!in_array($host, $allowed, true)) {
            cloud_api_error(-1, '来源域名不在白名单中');
        }
    }
}

function cloud_api_module_enabled(array $conf, string $module): bool
{
    $key = 'api_module_' . $module;
    if (!array_key_exists($key, $conf)) return true;
    $value = trim((string)$conf[$key]);
    return $value === '' || $value === '1';
}

function cloud_api_issue_token(array $user): array
{
    global $password_hash;
    $expire = time() + 2592000;
    $sid = md5((string)$user['username'] . (string)$user['password'] . (string)$password_hash);
    $token = authcode(intval($user['uid']) . "\t" . $sid . "\t" . $expire, 'ENCODE', SYS_KEY);
    return ['token' => $token, 'expires_at' => $expire, 'expires_in' => 2592000];
}

function cloud_api_authenticate(): array
{
    global $DB, $password_hash, $islogin2, $uid, $userrow;
    $header = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '')));
    if ($header === '' || stripos($header, 'Bearer ') !== 0) {
        cloud_api_error(-3, '缺少 Authorization: Bearer 令牌');
    }
    $token = trim(substr($header, 7));
    if ($token === '') cloud_api_error(-3, '令牌不能为空');
    $decoded = authcode($token, 'DECODE', SYS_KEY);
    if ($decoded === '') cloud_api_error(-3, 'Token 无效或已过期，请重新登录');
    $parts = explode("\t", (string)$decoded);
    if (count($parts) < 3) cloud_api_error(-3, 'Token 无效或已过期，请重新登录');
    $tokenUid = intval($parts[0]);
    $tokenSid = (string)$parts[1];
    $tokenExpire = intval($parts[2]);
    if ($tokenUid <= 0 || $tokenExpire <= time()) cloud_api_error(-3, 'Token 无效或已过期，请重新登录');
    $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $tokenUid]);
    if (!$user) cloud_api_error(-3, 'Token 无效或已过期，请重新登录');
    $expected = md5((string)$user['username'] . (string)$user['password'] . (string)$password_hash);
    if (!hash_equals($expected, $tokenSid)) cloud_api_error(-3, 'Token 无效或已过期，请重新登录');
    if (intval($user['enable']) !== 1) cloud_api_error(-4, '账号已被禁用');
    $islogin2 = true;
    $uid = intval($user['uid']);
    $userrow = $user;
    return $user;
}

function cloud_api_public_user(array $user): array
{
    return [
        'uid' => intval($user['uid']),
        'username' => (string)$user['username'],
        'nickname' => (string)($user['nickname'] ?? ''),
        'email' => (string)($user['email'] ?? ''),
        'level' => intval($user['level'] ?? 0),
    ];
}

function cloud_api_require_login_conf(array $conf): void
{
    if (empty($conf['userlogin']) || (string)$conf['userlogin'] !== '1') {
        cloud_api_error(-1, '未开启用户系统');
    }
}

function cloud_api_register_user(array $params): array
{
    global $DB, $conf, $clientip;
    cloud_api_require_login_conf($conf);
    $emailSender = new \lib\EmailSender();
    $emailEnabled = $emailSender->isReady();
    $username = trim((string)($params['username'] ?? ''));
    $password = (string)($params['password'] ?? '');
    $nickname = trim((string)($params['nickname'] ?? ''));
    $email = trim((string)($params['email'] ?? ''));
    $emailCode = trim((string)($params['email_code'] ?? ''));
    if ($username === '') cloud_api_error(-2, '用户名不能为空');
    if (!preg_match('/^[a-zA-Z0-9_]{4,20}$/', $username)) cloud_api_error(-2, '用户名必须为 4-20 位字母、数字或下划线');
    if ($password === '') cloud_api_error(-2, '密码不能为空');
    if (strlen($password) < 6 || strlen($password) > 64) cloud_api_error(-2, '密码长度需在 6-64 位之间');
    if ($nickname === '') $nickname = $username;
    if (mb_strlen($nickname, 'UTF-8') > 20) cloud_api_error(-2, '昵称不能超过 20 个字符');
    if ($emailEnabled) {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) cloud_api_error(-2, '请输入正确的邮箱地址');
        $emailVerify = new \lib\EmailVerify();
        if ($emailVerify->isEmailRegistered($email)) cloud_api_error(-1, '该邮箱已被注册');
        if ($emailCode === '') cloud_api_error(-2, '请输入邮箱验证码');
        $verifyResult = $emailVerify->verifyCode($email, $emailCode, 'register');
        if (($verifyResult['code'] ?? -1) !== 0) cloud_api_error(-1, '验证码错误或已过期');
    } else {
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) cloud_api_error(-2, '邮箱格式不正确');
        if ($email !== '') {
            $existsEmail = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE email=:email", [':email' => $email]));
            if ($existsEmail > 0) cloud_api_error(-1, '该邮箱已被使用');
        }
    }
    $exists = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE username=:username", [':username' => $username]));
    if ($exists > 0) cloud_api_error(-1, '用户名已存在');
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ok = $DB->exec("INSERT INTO pre_user (username,password,email,nickname,enable,regip,loginip,addtime,lasttime) VALUES (:username,:password,:email,:nickname,1,:regip,:loginip,NOW(),NOW())", [
        ':username' => $username,
        ':password' => $hash,
        ':email' => $email !== '' ? $email : null,
        ':nickname' => $nickname,
        ':regip' => $clientip,
        ':loginip' => $clientip,
    ]);
    if ($ok === false) cloud_api_error(-9, '注册失败，请稍后重试');
    $newUid = intval($DB->lastInsertId());
    $user = $DB->getRow("SELECT * FROM pre_user WHERE uid=:uid LIMIT 1", [':uid' => $newUid]);
    if (!$user) cloud_api_error(-9, '注册失败，请稍后重试');
    $issued = cloud_api_issue_token($user);
    return [
        'uid' => $newUid,
        'username' => $username,
        'nickname' => $nickname,
        'token' => $issued['token'],
        'expires_at' => $issued['expires_at'],
        'expires_in' => $issued['expires_in'],
    ];
}

function cloud_api_login_user(array $params): array
{
    global $DB, $conf, $clientip;
    cloud_api_require_login_conf($conf);
    $username = trim((string)($params['username'] ?? ''));
    $password = (string)($params['password'] ?? '');
    if ($username === '' || $password === '') cloud_api_error(-2, '用户名和密码不能为空');
    if (!\lib\LoginRateLimiter::isAllowed('user', (string) $clientip, 10, 900)) cloud_api_error(-8, '登录尝试过多，请 15 分钟后重试');
    $user = $DB->getRow("SELECT * FROM pre_user WHERE username=:username LIMIT 1", [':username' => $username]);
    if (!$user || !password_verify($password, (string)$user['password'])) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        cloud_api_error(-1, '用户名或密码错误');
    }
    if (intval($user['enable']) !== 1) {
        \lib\LoginRateLimiter::recordFailure('user', (string) $clientip, 10, 900);
        cloud_api_error(-4, '账号已被禁用');
    }
    \lib\LoginRateLimiter::reset('user', (string) $clientip, 10, 900);
    $DB->exec("UPDATE pre_user SET loginip=:loginip, login_count=login_count+1, lasttime=NOW() WHERE uid=:uid", [':loginip' => $clientip, ':uid' => intval($user['uid'])]);
    $issued = cloud_api_issue_token($user);
    return [
        'token' => $issued['token'],
        'expires_at' => $issued['expires_at'],
        'expires_in' => $issued['expires_in'],
        'user' => cloud_api_public_user($user),
    ];
}

try {
    cloud_api_apply_cors($conf);
    if (empty($conf['api_open']) || (string)$conf['api_open'] !== '1') {
        cloud_api_error(-5, '系统 API 未开启');
    }
    $params = cloud_api_params();
    $action = trim((string)($params['action'] ?? ''));
    if ($action === '') cloud_api_error(-2, '缺少 action 参数');
    $definition = $apiManifest['actions'][$action] ?? null;
    if (!is_array($definition)) cloud_api_error(-2, '未知的 action');
    $module = (string)$definition['module'];
    if (!cloud_api_module_enabled($conf, $module)) {
        cloud_api_error(-5, '该模块接口未开放：' . $module);
    }
    $isPublic = !empty($definition['public']);
    $authUser = null;
    if (!$isPublic) $authUser = cloud_api_authenticate();

    switch ($action) {
        case 'system_info': {
            $modules = [];
            foreach ($apiManifest['modules'] as $code => $meta) $modules[$code] = cloud_api_module_enabled($conf, $code);
            $emailSender = new \lib\EmailSender();
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success([
                'api_version' => $apiManifest['version'],
                'modules' => $modules,
                'registration_open' => !empty($conf['userlogin']) && (string)$conf['userlogin'] === '1',
                'email_verification_required' => $emailSender->isReady(),
                'upload' => ['limit_mb' => intval($conf['upload_size'] ?? 0), 'chunk_size' => 8 * 1024 * 1024],
                'payment_methods' => $shop->paymentMethods(),
            ]);
        }
        case 'register_send_code': {
            cloud_api_require_login_conf($conf);
            $email = trim((string)($params['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) cloud_api_error(-2, '邮箱格式不正确');
            $emailSender = new \lib\EmailSender();
            if (!$emailSender->isReady()) cloud_api_error(-1, '邮件服务未启用');
            $emailVerify = new \lib\EmailVerify();
            if ($emailVerify->isEmailRegistered($email)) cloud_api_error(-1, '该邮箱已被注册');
            $res = $emailVerify->sendCode($email, 'register');
            if (($res['code'] ?? -1) !== 0) cloud_api_error(-1, (string)($res['msg'] ?? '发送失败'));
            cloud_api_success(['sent' => true, 'expires_in' => 600]);
        }
        case 'register': {
            cloud_api_success(cloud_api_register_user($params));
        }
        case 'login': {
            cloud_api_success(cloud_api_login_user($params));
        }
        case 'account_profile': {
            $u = $authUser;
            cloud_api_success([
                'uid' => intval($u['uid']),
                'username' => (string)$u['username'],
                'nickname' => (string)($u['nickname'] ?? ''),
                'email' => (string)($u['email'] ?? ''),
                'level' => intval($u['level'] ?? 0),
                'enable' => intval($u['enable'] ?? 0),
                'addtime' => $u['addtime'] ?? null,
                'lasttime' => $u['lasttime'] ?? null,
                'loginip' => (string)($u['loginip'] ?? ''),
            ]);
        }
        case 'account_update': {
            $nickname = trim((string)($params['nickname'] ?? ''));
            $email = trim((string)($params['email'] ?? ''));
            if ($nickname === '') cloud_api_error(-2, '昵称不能为空');
            if (mb_strlen($nickname, 'UTF-8') > 20) cloud_api_error(-2, '昵称不能超过 20 个字符');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) cloud_api_error(-2, '邮箱格式不正确');
            if ($email !== '' && $email !== (string)($authUser['email'] ?? '')) {
                $exists = intval($DB->getColumn("SELECT COUNT(*) FROM pre_user WHERE email=:email AND uid!=:uid", [':email' => $email, ':uid' => intval($authUser['uid'])]));
                if ($exists > 0) cloud_api_error(-1, '邮箱已被其他用户使用');
            }
            $ok = $DB->exec("UPDATE pre_user SET nickname=:nickname, email=:email WHERE uid=:uid", [':nickname' => $nickname, ':email' => $email !== '' ? $email : null, ':uid' => intval($authUser['uid'])]);
            if ($ok === false) cloud_api_error(-9, '更新失败');
            cloud_api_success(['nickname' => $nickname, 'email' => $email]);
        }
        case 'account_change_password': {
            $old = (string)($params['old_password'] ?? '');
            $new = (string)($params['new_password'] ?? '');
            $confirm = (string)($params['confirm_password'] ?? '');
            if ($old === '' || $new === '' || $confirm === '') cloud_api_error(-2, '请填写完整的密码信息');
            if (!password_verify($old, (string)$authUser['password'])) cloud_api_error(-1, '原密码错误');
            if (strlen($new) < 6 || strlen($new) > 64) cloud_api_error(-2, '新密码长度需在 6-64 位之间');
            if ($new !== $confirm) cloud_api_error(-2, '两次输入的新密码不一致');
            $ok = $DB->exec("UPDATE pre_user SET password=:password WHERE uid=:uid", [':password' => password_hash($new, PASSWORD_DEFAULT), ':uid' => intval($authUser['uid'])]);
            if ($ok === false) cloud_api_error(-9, '密码修改失败');
            cloud_api_success(['changed' => true, 'relogin_required' => true]);
        }
        case 'file_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileList($params));
        }
        case 'file_info': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['file' => $drive->fileInfo($params)]);
        }
        case 'file_rename': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['file' => $drive->fileRename($params)]);
        }
        case 'file_delete': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileDelete($params));
        }
        case 'file_batch_delete': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileBatchDelete($params));
        }
        case 'file_toggle_hide': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileToggleHide($params));
        }
        case 'file_set_password': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileSetPassword($params));
        }
        case 'file_get_password': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileGetPassword($params));
        }
        case 'file_set_description': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileSetDescription($params));
        }
        case 'file_get_description': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileGetDescription($params));
        }
        case 'file_set_price': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileSetPrice($params));
        }
        case 'file_batch_rename': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileBatchRename($params));
        }
        case 'file_batch_set_password': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileBatchSetPassword($params));
        }
        case 'file_copy': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileCopy($params));
        }
        case 'file_batch_copy': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileBatchCopy($params));
        }
        case 'file_move': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileMove($params));
        }
        case 'upload_prepare': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $upload = new CloudApiUpload($DB, (int)$authUser['uid'], $conf, $stor, $drive, $authUser);
            cloud_api_success($upload->prepare($params));
        }
        case 'upload_part': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $upload = new CloudApiUpload($DB, (int)$authUser['uid'], $conf, $stor, $drive, $authUser);
            cloud_api_success($upload->part($params, $_FILES));
        }
        case 'upload_complete': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $upload = new CloudApiUpload($DB, (int)$authUser['uid'], $conf, $stor, $drive, $authUser);
            cloud_api_success($upload->complete($params));
        }
        case 'recycle_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->recycleList($params));
        }
        case 'recycle_restore': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->recycleRestore($params));
        }
        case 'recycle_purge': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->recyclePurge($params));
        }
        case 'folder_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->folderList($params));
        }
        case 'folder_create': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['folder' => $drive->folderCreate($params)]);
        }
        case 'folder_rename': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['folder' => $drive->folderRename($params)]);
        }
        case 'folder_delete': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->folderDelete($params));
        }
        case 'folder_sort': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->folderSort($params));
        }
        case 'folder_move': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->folderMove($params));
        }
        case 'folder_share_get': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['folder' => $drive->folderShareGet($params)]);
        }
        case 'folder_share_set': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['folder' => $drive->folderShareSet($params)]);
        }
        case 'file_share_get': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['file' => $drive->fileShareGet($params)]);
        }
        case 'file_share_set': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success(['file' => $drive->fileShareSet($params)]);
        }
        case 'file_share_revoke': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->fileShareRevoke($params));
        }
        case 'share_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->shareList($params));
        }
        case 'transfer_preview': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->transferPreview($params));
        }
        case 'transfer': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            cloud_api_success($drive->transfer($params));
        }
        case 'quota_info': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->info());
        }
        case 'stats_summary': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->statsSummary());
        }
        case 'disk_usage': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->diskUsage());
        }
        case 'traffic_logs': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->trafficLogs($params));
        }
        case 'redeem': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->redeem($params));
        }
        case 'redeem_history': {
            $quota = new CloudApiQuota($DB, (int)$authUser['uid'], $conf);
            cloud_api_success($quota->redeemHistory($params));
        }
        case 'shop_products': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->products());
        }
        case 'shop_order_create': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            $res = $shop->orderCreate($params);
            $paid = !empty($res['paid']);
            unset($res['paid']);
            cloud_api_success(['order' => $res, 'paid' => $paid]);
        }
        case 'shop_order_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->orderList($params));
        }
        case 'shop_order_detail': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['order' => $shop->orderDetail($params)]);
        }
        case 'shop_order_submit_paid': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['order' => $shop->orderSubmitPaid($params)]);
        }
        case 'shop_order_cancel': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['order' => $shop->orderCancel($params)]);
        }
        case 'file_order_create': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            $res = $shop->fileOrderCreate($params);
            $already = !empty($res['already_entitled']);
            $paid = !empty($res['paid']);
            unset($res['already_entitled'], $res['paid']);
            cloud_api_success(['order' => $res, 'already_entitled' => $already, 'paid' => $paid]);
        }
        case 'file_order_detail': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['order' => $shop->fileOrderDetail($params)]);
        }
        case 'file_order_list': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->fileOrderList($params));
        }
        case 'file_order_submit_paid': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['order' => $shop->fileOrderSubmitPaid($params)]);
        }
        case 'wallet_info': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->walletInfo());
        }
        case 'wallet_ledger': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->walletLedger($params));
        }
        case 'wallet_withdraw': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success(['withdrawal' => $shop->walletWithdraw($params, $_FILES)]);
        }
        case 'wallet_withdrawals': {
            $drive = new CloudApiDrive($DB, (int)$authUser['uid'], $conf, $authUser);
            $shop = new CloudApiShop($DB, (int)$authUser['uid'], $conf, $drive, $authUser);
            cloud_api_success($shop->walletWithdrawals($params));
        }
        case 'message_list': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->conversations());
        }
        case 'message_thread': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->thread($params));
        }
        case 'message_mark_read': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->markRead($params));
        }
        case 'message_send': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->send($params));
        }
        case 'message_reply': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->reply($params));
        }
        case 'message_delete': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->delete($params));
        }
        case 'message_unread': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->unread());
        }
        case 'announcement_list': {
            $messages = new CloudApiMessages($DB, (int)$authUser['uid']);
            cloud_api_success($messages->announcements($params));
        }
        default:
            cloud_api_error(-2, '未知的 action');
    }
} catch (CloudApiException $e) {
    cloud_api_error(intval($e->getCode()) ?: -1, $e->getMessage());
} catch (Throwable $e) {
    error_log('API error: ' . $e->getMessage());
    cloud_api_error(-9, '服务器内部错误，请稍后重试');
}
