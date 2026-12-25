<?php

declare(strict_types=1);

require_once __DIR__ . '/src/Core/Bootstrap.php';

$options = isset($bootOptions) && is_array($bootOptions) ? $bootOptions : [];
\RainbowDrive\Core\Bootstrap::boot($options);
unset($options, $bootOptions);
