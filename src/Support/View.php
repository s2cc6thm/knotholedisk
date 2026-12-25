<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use RainbowDrive\Core\App;
use RuntimeException;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        $root = defined('ROOT') ? ROOT : dirname(__DIR__, 2) . '/';
        $path = $root . 'templates/' . ltrim($template, '/');
        if (!str_ends_with($path, '.php')) {
            $path .= '.php';
        }
        if (!is_file($path)) {
            throw new RuntimeException('Template not found: ' . $template);
        }
        $renderer = require $path;
        if (!is_callable($renderer)) {
            throw new RuntimeException('Template must return a callable: ' . $template);
        }
        $renderer($data);
    }

    public static function page(string $template, array $data = []): void
    {
        $shared = self::sharedData($data);
        self::render('layout/header', $shared);
        self::render($template, $shared);
        self::render('layout/footer', $shared);
    }

    public static function admin(string $template, array $data = []): void
    {
        $conf = App::hasDb() ? App::conf() : [];
        $shared = array_merge([
            'conf' => $conf,
            'pageCss' => [],
            'pageJs' => [],
            'cdnCss' => [],
            'cdnJs' => [],
            'bodyClassExtra' => '',
            'title' => (string) ($conf['title'] ?? '管理中心'),
        ], $data);
        $shared['pageCss'] = self::normalizeAssets($shared['pageCss']);
        $shared['pageJs'] = self::normalizeAssets($shared['pageJs']);
        self::render('admin/layout/header', $shared);
        self::render($template, $shared);
        self::render('admin/layout/footer', $shared);
    }

    public static function toastRedirect(
        string $message,
        string $redirectUrl,
        int $icon = 1,
        int $durationMs = 900,
        string $assetPrefix = 'assets/'
    ): never {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }
        self::render('common/toast_redirect', [
            'message' => $message,
            'redirectUrl' => $redirectUrl,
            'icon' => $icon,
            'durationMs' => $durationMs,
            'assetPrefix' => $assetPrefix,
        ]);
        exit;
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function sharedData(array $data = []): array
    {
        $conf = App::hasDb() ? App::conf() : [];
        $nav = Navigation::build($conf);
        $shared = array_merge([
            'conf' => $conf,
            'nav' => $nav,
            'title' => (string) ($conf['title'] ?? ''),
            'pageCss' => [],
            'pageJs' => [],
            'cdnCss' => [],
            'cdnJs' => [],
            'bodyClassExtra' => '',
        ], $data);
        $shared['pageCss'] = self::normalizeAssets($shared['pageCss']);
        $shared['pageJs'] = self::normalizeAssets($shared['pageJs']);
        $shared['cdnCss'] = self::normalizeAssets($shared['cdnCss']);
        $shared['cdnJs'] = self::normalizeAssets($shared['cdnJs']);
        $shared['bodyClass'] = ($nav['isHomePage'] ? 'is-home' : 'is-inner');
        $extra = trim((string) $shared['bodyClassExtra']);
        if ($extra !== '') {
            $shared['bodyClass'] .= ' ' . $extra;
        }
        return $shared;
    }

    private static function normalizeAssets(mixed $assets): array
    {
        if (is_string($assets)) {
            return $assets === '' ? [] : [$assets];
        }
        if (!is_array($assets)) {
            return [];
        }
        $normalized = [];
        foreach ($assets as $asset) {
            $asset = trim((string) $asset);
            if ($asset !== '') {
                $normalized[] = $asset;
            }
        }
        return $normalized;
    }
}
