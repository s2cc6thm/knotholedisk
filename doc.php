<?php

declare(strict_types=1);

use RainbowDrive\Api\Manifest\ApiManifest;
use RainbowDrive\Billing\ShopHelper;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Core\App;
use RainbowDrive\Support\View;

$bootOptions = ['session' => false, 'tx_protect' => false];
require __DIR__ . '/bootstrap.php';

$conf = App::conf();
$manifest = ApiManifest::all();
$baseUrl = ShopFormatter::baseUrl();
$apiEnabled = !empty($conf['api_open']) && (string) $conf['api_open'] === '1';
$moduleEnabled = static function (string $code) use ($conf): bool {
    $key = 'api_module_' . $code;
    if (!array_key_exists($key, $conf)) {
        return true;
    }
    $value = trim((string) $conf[$key]);
    return $value === '' || $value === '1';
};
$moduleActions = [];
foreach ($manifest['actions'] as $actionName => $actionMeta) {
    $moduleActions[$actionMeta['module']][] = [$actionName, $actionMeta];
}
$moduleAvailable = [];
foreach ($manifest['modules'] as $moduleCode => $moduleMeta) {
    $moduleAvailable[$moduleCode] = $apiEnabled && $moduleEnabled($moduleCode);
}

View::render('pages/doc', [
    'title' => 'API 接口文档 - ' . (string) ($conf['title'] ?? ''),
    'siteTitle' => (string) ($conf['title'] ?? ''),
    'manifest' => $manifest,
    'baseUrl' => $baseUrl,
    'apiEnabled' => $apiEnabled,
    'moduleActions' => $moduleActions,
    'moduleAvailable' => $moduleAvailable,
]);
