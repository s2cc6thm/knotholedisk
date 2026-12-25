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
if (!defined('SDK_ROOT')) {
    define('SDK_ROOT', ROOT . 'includes/');
}
if (!defined('APP_BOOTED')) {
    define('APP_BOOTED', true);
}
if (!defined('SYS_KEY')) {
    define('SYS_KEY', 'unit-test-sys-key');
}
