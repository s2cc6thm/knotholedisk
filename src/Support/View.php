<?php

declare(strict_types=1);

namespace KnotholeDisk\Support;

use Throwable;
use RuntimeException;
use KnotholeDisk\Core\App;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Http\ApplicationContext;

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

    public static function capture(string $template, array $data = []): string
    {
        ob_start();
        try {
            self::render($template, $data);
            $output = ob_get_clean();
            return is_string($output) ? $output : '';
        } catch (Throwable $e) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    public static function htmlPage(string $template, array $data = []): string
    {
        $shared = self::sharedData($data);
        return self::capture('layout/header', $shared)
            . self::capture($template, $shared)
            . self::capture('layout/footer', $shared);
    }

    public static function htmlPageForContext(ApplicationContext $context, string $template, array $data = []): string
    {
        return self::htmlPage($template, array_merge(['csrfToken' => $context->csrf()->token()], $data));
    }

    public static function htmlAdmin(string $template, array $data = []): string
    {
        $conf = App::hasDb() ? App::conf() : [];
        $request = App::hasRequest() ? App::request() : null;
        $shared = array_merge([
            'currentPage' => $request !== null ? basename($request->scriptName, '.php') : '',
            'currentMode' => $request !== null ? $request->queryString('mode') : '',
            'settingsActive' => $request !== null && in_array(basename($request->scriptName, '.php'), ['set', 'set_stor', 'set_email', 'payment', 'recycle_cron', 'operations', 'update'], true) ? 'active' : '',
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
        return self::capture('admin/layout/header', $shared)
            . self::capture($template, $shared)
            . self::capture('admin/layout/footer', $shared);
    }

    public static function htmlAdminForContext(ApplicationContext $context, string $template, array $data = []): string
    {
        return self::htmlAdmin($template, array_merge([
            'csrfToken' => $context->csrf()->token(),
            'currentPage' => basename($context->request->scriptName, '.php'),
            'currentMode' => $context->request->queryString('mode'),
            'settingsActive' => in_array(basename($context->request->scriptName, '.php'), ['set', 'set_stor', 'set_email', 'payment', 'recycle_cron', 'operations', 'update'], true) ? 'active' : '',
        ], $data));
    }

    public static function toastRedirectResponse(
        string $message,
        string $redirectUrl,
        int $icon = 1,
        int $durationMs = 900,
        string $assetPrefix = 'assets/'
    ): Response {
        return Response::html(self::capture('common/toast_redirect', [
            'message' => $message,
            'redirectUrl' => $redirectUrl,
            'icon' => $icon,
            'durationMs' => $durationMs,
            'assetPrefix' => $assetPrefix,
        ]));
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function sharedData(array $data = []): array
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
