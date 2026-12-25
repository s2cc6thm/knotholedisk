<?php

declare(strict_types=1);

use RainbowDrive\Admin\SettingsAdminService;
use RainbowDrive\Core\App;
use RainbowDrive\Core\Request;
use RainbowDrive\Core\JsonResponse;
use RainbowDrive\Support\Security;

if (!defined('APP_BOOTED') || !defined('IN_ADMIN_ACTION')) {
    http_response_code(404);
    exit;
}

$act = Request::str($_GET, 'act');

switch ($act) {
    case 'set':
        if (!Security::csrfVerify()) {
            JsonResponse::error('CSRF TOKEN ERROR');
        }
        $service = new SettingsAdminService(App::db());
        try {
            $service->saveAll($_POST);
        } catch (InvalidArgumentException $e) {
            JsonResponse::error($e->getMessage());
        }
        JsonResponse::success([], 'succ');
        break;
}
