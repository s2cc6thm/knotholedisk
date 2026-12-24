<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/bootstrap.php';

use RainbowDrive\Update\ManifestSigner;
use RainbowDrive\Update\UpdateConfig;

$options = getopt('', [
    'tag:',
    'zip:',
    'output:',
    'repo::',
    'notes-file::',
    'min-php::',
    'common-php::',
    'config-php::',
]);

$tag = isset($options['tag']) ? trim((string) $options['tag']) : '';
$zipPath = isset($options['zip']) ? trim((string) $options['zip']) : '';
$outputPath = isset($options['output']) ? trim((string) $options['output']) : '';
$repo = isset($options['repo']) && trim((string) $options['repo']) !== ''
    ? trim((string) $options['repo'])
    : UpdateConfig::DEFAULT_REPO;
$notesFile = isset($options['notes-file']) ? trim((string) $options['notes-file']) : '';
$minPhp = isset($options['min-php']) && trim((string) $options['min-php']) !== ''
    ? trim((string) $options['min-php'])
    : '8.0.0';
$commonPhpPath = isset($options['common-php']) && trim((string) $options['common-php']) !== ''
    ? trim((string) $options['common-php'])
    : dirname(__DIR__) . '/includes/common.php';
$configPhpPath = isset($options['config-php']) && trim((string) $options['config-php']) !== ''
    ? trim((string) $options['config-php'])
    : dirname(__DIR__) . '/includes/update_config.php';

if ($tag === '' || $zipPath === '' || $outputPath === '') {
    fwrite(STDERR, "Missing required options: --tag, --zip, --output\n");
    exit(1);
}

if (!is_file($zipPath) || filesize($zipPath) <= 0) {
    fwrite(STDERR, "Update zip not found or empty: {$zipPath}\n");
    exit(1);
}

$privateKey = trim((string) getenv('UPDATE_SIGNING_PRIVATE_KEY'));
if ($privateKey === '') {
    fwrite(STDERR, "Environment variable UPDATE_SIGNING_PRIVATE_KEY is required\n");
    exit(1);
}

$commonCode = @file_get_contents($commonPhpPath);
if (!is_string($commonCode)) {
    fwrite(STDERR, "Unable to read common.php: {$commonPhpPath}\n");
    exit(1);
}

if (!preg_match("/define\(\s*'APP_VERSION'\s*,\s*'([^']+)'\s*\)/", $commonCode, $verMatch)) {
    fwrite(STDERR, "APP_VERSION constant not found in {$commonPhpPath}\n");
    exit(1);
}
if (!preg_match("/define\(\s*'VERSION_CODE'\s*,\s*(\d+)\s*\)/", $commonCode, $codeMatch)) {
    fwrite(STDERR, "VERSION_CODE constant not found in {$commonPhpPath}\n");
    exit(1);
}

$versionName = trim($verMatch[1]);
$versionCode = (int) $codeMatch[1];

if (!preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $versionName)) {
    fwrite(STDERR, "Invalid semantic version in APP_VERSION: {$versionName}\n");
    exit(1);
}

$normalizedTagVersion = ltrim($tag, 'vV');
if ($normalizedTagVersion !== $versionName) {
    fwrite(STDERR, "Release tag ({$tag}) does not match APP_VERSION ({$versionName})\n");
    exit(1);
}

$changelog = '';
if ($notesFile !== '' && is_file($notesFile)) {
    $rawNotes = file_get_contents($notesFile);
    if (is_string($rawNotes)) {
        $changelog = trim($rawNotes);
    }
}

$mirrorsEnv = trim((string) getenv('UPDATE_DOWNLOAD_MIRRORS'));
$mirrors = UpdateConfig::defaultDownloadMirrors();
if ($mirrorsEnv !== '') {
    $parsedMirrors = [];
    foreach (explode(',', $mirrorsEnv) as $item) {
        $normalized = UpdateConfig::normalizeMirrorPrefix($item);
        if ($normalized !== null && !in_array($normalized, $parsedMirrors, true)) {
            $parsedMirrors[] = $normalized;
        }
    }
    if (!empty($parsedMirrors)) {
        $mirrors = $parsedMirrors;
    }
}

$assetName = basename($zipPath);
$assetSize = (int) filesize($zipPath);
$assetSha256 = strtolower((string) hash_file('sha256', $zipPath));

$manifest = [
    'schema_version' => 1,
    'repo' => $repo,
    'version_name' => $versionName,
    'version_code' => $versionCode,
    'tag' => $tag,
    'published_at' => gmdate('c'),
    'min_php' => $minPhp,
    'changelog' => $changelog,
    'release_url' => "https://github.com/{$repo}/releases/tag/{$tag}",
    'asset' => [
        'name' => $assetName,
        'size' => $assetSize,
        'sha256' => $assetSha256,
        'download_url' => "https://github.com/{$repo}/releases/download/{$tag}/{$assetName}",
    ],
    'download_mirrors' => $mirrors,
];

$signedManifest = ManifestSigner::sign($manifest, $privateKey);

if (is_file($configPhpPath)) {
    $configCode = file_get_contents($configPhpPath);
    if (is_string($configCode) && preg_match("/define\(\s*'UPDATE_MANIFEST_PUBLIC_KEY'\s*,\s*'([^']*)'\s*\)/", $configCode, $pubMatch)) {
        $configuredPubKey = trim($pubMatch[1]);
        if ($configuredPubKey !== '') {
            $verifyError = null;
            if (!ManifestSigner::verify($signedManifest, $configuredPubKey, $verifyError)) {
                fwrite(STDERR, "Signed manifest failed self-verification against UPDATE_MANIFEST_PUBLIC_KEY: {$verifyError}\n");
                exit(1);
            }
        }
    }
}

$outputDir = dirname($outputPath);
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0775, true);
}

$json = json_encode($signedManifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
file_put_contents($outputPath, $json . "\n");

echo "Built signed manifest for {$versionName} (#{$versionCode}) -> {$outputPath}\n";
