<?php

declare(strict_types=1);

$vendorAutoload = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($vendorAutoload)) {
    require_once $vendorAutoload;
} else {
    require_once dirname(__DIR__) . '/src/Support/Psr4Autoloader.php';
    $loader = new \RainbowDrive\Support\Psr4Autoloader();
    $loader->addNamespace('RainbowDrive\\', dirname(__DIR__) . '/src');
    $loader->register();
}

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__) . '/');
}
if (!defined('SYSTEM_ROOT')) {
    define('SYSTEM_ROOT', ROOT . 'includes/');
}
if (!defined('IN_CRONLITE')) {
    define('IN_CRONLITE', true);
}

$GLOBALS['__test_guest_file_ids'] = [];
$GLOBALS['__test_blob_deleted'] = [];
$GLOBALS['__test_business_events'] = [];

if (!function_exists('get_guest_file_ids')) {
    function get_guest_file_ids(): array
    {
        return $GLOBALS['__test_guest_file_ids'];
    }
}

if (!function_exists('business_log_event')) {
    function business_log_event($entityType, $entityId, $action, array $metadata = [], $actorType = 'system', $actorId = 0): void
    {
        $GLOBALS['__test_business_events'][] = [$entityType, $entityId, $action, $metadata, $actorType, $actorId];
    }
}

if (!function_exists('blob_delete_physical_if_unreferenced')) {
    function blob_delete_physical_if_unreferenced($hash): void
    {
        $GLOBALS['__test_blob_deleted'][] = $hash;
    }
}
