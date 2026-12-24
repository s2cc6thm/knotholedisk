<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/bootstrap.php';

use RainbowDrive\Update\ManifestSigner;

$pair = ManifestSigner::generateKeyPair();

echo "UPDATE_MANIFEST_PUBLIC_KEY (put into includes/update_config.php):" . PHP_EOL;
echo $pair['public_key'] . PHP_EOL . PHP_EOL;
echo "UPDATE_SIGNING_PRIVATE_KEY (put into GitHub Repository Secrets, never commit):" . PHP_EOL;
echo $pair['private_key'] . PHP_EOL;
