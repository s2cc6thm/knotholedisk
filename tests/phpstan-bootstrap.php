<?php

declare(strict_types=1);

if (!defined('ROOT')) {
    define('ROOT', dirname(__DIR__) . '/');
}
if (!defined('SYSTEM_ROOT')) {
    define('SYSTEM_ROOT', ROOT . 'includes/');
}
if (!defined('SYS_KEY')) {
    define('SYS_KEY', '');
}
require_once SYSTEM_ROOT . 'version.php';
