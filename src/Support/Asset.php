<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use Exception;
use Throwable;

final class Asset
{
    public static function assetUrl($path, $prefix = null) {
    	$path = ltrim((string) $path, '/');
    	$prefix = $prefix === null ? 'assets/' : (string) $prefix;
    	$prefix = rtrim($prefix, '/') . '/';
    	$file = ROOT . 'assets/' . $path;
    	$version = is_file($file) ? (string) filemtime($file) : (defined('VERSION') ? (string) VERSION : '1');
    	return $prefix . $path . '?v=' . rawurlencode($version);
    }
}
