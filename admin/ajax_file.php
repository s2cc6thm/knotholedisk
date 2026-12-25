<?php

declare(strict_types=1);

use RainbowDrive\Admin\FileAdminService;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Core\Request;
use RainbowDrive\Storage\StorageFactory;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;

define('IN_ADMIN', true);
$bootOptions = ['session' => true];
require dirname(__DIR__) . '/bootstrap.php';

if (!defined('APP_BOOTED')) {
    http_response_code(404);
    exit;
}

Auth::requireAdmin('login.php');

if (!Http::checkRefererHost()) {
    JsonResponse::send(['code' => 403], 403);
}

$db = App::db();
$conf = App::conf();
$stor = App::hasStor() ? App::stor() : StorageFactory::create((string) ($conf['storage'] ?? 'local'), $conf);
$service = new FileAdminService($db, $stor, $conf, App::clientIp());
$act = Request::str($_POST, 'act', Request::str($_GET, 'act'));
$requireCsrf = static function (): void {
    if (!Request::isPost()) {
        JsonResponse::send(['code' => -1, 'msg' => '请求方法无效'], 405);
    }
    if (!Security::csrfVerify(Request::str($_POST, 'csrf_token'))) {
        JsonResponse::send(['code' => -1, 'msg' => '请求已失效，请刷新页面后重试'], 403);
    }
};

switch ($act) {
    case 'fileList':
        JsonResponse::send($service->actionFileList($_POST));
        break;
    case 'setBlock':
        $requireCsrf();
        $ok = $service->setBlock(Request::int($_POST, 'id'), Request::int($_POST, 'status') === 1 ? 1 : 0);
        if ($ok) {
            JsonResponse::success([], '修改成功！');
        }
        JsonResponse::error('修改失败');
        break;
    case 'delFile':
        $requireCsrf();
        $result = $service->deleteById(Request::int($_POST, 'id'));
        if (intval($result['code']) === 0) {
            JsonResponse::success([], (string) $result['msg']);
        }
        JsonResponse::error((string) $result['msg']);
        break;
    case 'operation':
        $requireCsrf();
        $checkbox = isset($_POST['checkbox']) && is_array($_POST['checkbox']) ? $_POST['checkbox'] : [];
        $result = $service->operation(Request::int($_POST, 'status'), $checkbox);
        if (intval($result['code']) === 0) {
            JsonResponse::success([], (string) $result['msg']);
        }
        JsonResponse::error((string) $result['msg']);
        break;
    case 'getFileInfo':
        $info = $service->getFileInfo(Request::int($_GET, 'id'));
        if ($info === false) {
            JsonResponse::error('当前文件不存在！');
        }
        JsonResponse::send($info);
        break;
    case 'saveFileInfo':
        $requireCsrf();
        $result = $service->saveFileInfo($_POST);
        if (intval($result['code']) === 0) {
            JsonResponse::success([], (string) $result['msg']);
        }
        JsonResponse::error((string) $result['msg']);
        break;
    default:
        JsonResponse::error('No Act', ApiCode::NO_ACTION->value);
}
