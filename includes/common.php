<?php

declare(strict_types=1);

if (defined('IN_CRONLITE')) return;

define('IN_CRONLITE', true);

require_once dirname(__FILE__) . '/../src/Core/Bootstrap.php';

$__legacyBootOptions = [
    'session' => empty($nosession),
    'tx_protect' => empty($nosecu),
    'install' => !empty($install),
    'debug' => !empty($debug),
];

$__bootContext = \RainbowDrive\Core\Bootstrap::boot($__legacyBootOptions);
extract($__bootContext, EXTR_OVERWRITE);
unset($__bootContext, $__legacyBootOptions);
