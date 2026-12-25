<?php

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__) . '/');
}
if (!defined('SDK_ROOT')) {
    define('SDK_ROOT', ROOT . 'includes/');
}
if (!defined('SYS_KEY')) {
    define('SYS_KEY', '');
}
require_once ROOT . 'config/version.php';
