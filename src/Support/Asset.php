<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use InvalidArgumentException;

final class Asset
{
    private const CDN_RESOURCES = [
        'jquery_js' => 'https://s4.zstatic.net/ajax/libs/jquery/1.12.4/jquery.min.js',
        'bootstrap_css' => 'https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/css/bootstrap.min.css',
        'bootstrap_js' => 'https://s4.zstatic.net/ajax/libs/twitter-bootstrap/3.4.1/js/bootstrap.min.js',
        'font_awesome_css' => 'https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css',
        'layer_js' => 'https://s4.zstatic.net/ajax/libs/layer/3.5.1/layer.js',
        'aplayer_css' => 'https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.css',
        'aplayer_js' => 'https://s4.zstatic.net/ajax/libs/aplayer/1.10.1/APlayer.min.js',
        'hls_js' => 'https://s4.zstatic.net/ajax/libs/hls.js/1.5.17/hls.min.js',
        'flv_js' => 'https://s4.zstatic.net/ajax/libs/flv.js/1.6.2/flv.min.js',
        'clipboard_js' => 'https://s4.zstatic.net/ajax/libs/clipboard.js/1.7.1/clipboard.min.js',
        'chart_js' => 'https://s4.zstatic.net/ajax/libs/Chart.js/4.4.1/chart.umd.min.js',
    ];

    public static function url(string $path, ?string $prefix = null): string
    {
        $path = ltrim($path, '/');
        $prefix = $prefix === null ? 'assets/' : $prefix;
        $prefix = rtrim($prefix, '/') . '/';
        $root = defined('ROOT') ? ROOT : dirname(__DIR__, 2) . '/';
        $file = $root . 'assets/' . $path;
        $version = is_file($file) ? (string) filemtime($file) : (defined('VERSION') ? (string) VERSION : '1');
        return $prefix . $path . '?v=' . rawurlencode($version);
    }

    public static function cdn(string $name): string
    {
        if (!isset(self::CDN_RESOURCES[$name])) {
            throw new InvalidArgumentException('Unknown CDN resource: ' . $name);
        }
        return self::CDN_RESOURCES[$name];
    }
}
