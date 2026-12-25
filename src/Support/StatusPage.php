<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use RainbowDrive\Core\App;

final class StatusPage
{
    public static function escape(mixed $value): string
    {
        return View::e($value);
    }

    public static function basePath(): string
    {
        return SitePath::basePath();
    }

    public static function asset(string $path): string
    {
        $clean = ltrim($path, '/');
        $file = dirname(__DIR__, 2) . '/assets/' . $clean;
        $version = is_file($file) ? (string) filemtime($file) : '1';
        return SitePath::assetUrl($clean) . '?v=' . rawurlencode($version);
    }

    public static function render(array $options = []): never
    {
        $httpCode = isset($options['code']) ? (int) $options['code'] : 200;
        if ($httpCode >= 100 && $httpCode < 600 && !headers_sent()) {
            http_response_code($httpCode);
        }
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }

        $basePath = self::basePath();
        $siteTitleRaw = isset($options['site_title']) && $options['site_title'] !== ''
            ? (string) $options['site_title']
            : (string) App::setting('title', '树洞网盘');
        $titleLen = function_exists('mb_strlen') ? mb_strlen($siteTitleRaw, 'UTF-8') : strlen($siteTitleRaw);
        if ($titleLen > 2 && function_exists('mb_substr')) {
            $brandMain = mb_substr($siteTitleRaw, 0, $titleLen - 2, 'UTF-8');
            $brandAccent = mb_substr($siteTitleRaw, -2, null, 'UTF-8');
        } else {
            $brandMain = $siteTitleRaw;
            $brandAccent = '';
        }

        $tone = isset($options['tone']) ? (string) $options['tone'] : 'primary';
        $boxClassMap = [
            'primary' => 'is-sky',
            'info' => 'is-sky',
            'danger' => 'is-pulse',
            'warning' => 'is-warning',
            'success' => 'is-earth',
            'purple' => 'is-elegance',
        ];
        $boxClass = $boxClassMap[$tone] ?? 'is-sky';

        $badgeToneMap = [
            'danger' => 'is-danger',
            'warning' => 'is-warning',
            'primary' => 'is-primary',
            'info' => 'is-primary',
        ];
        $badgeClass = $badgeToneMap[$tone] ?? '';

        $icon = isset($options['icon']) && $options['icon'] !== '' ? (string) $options['icon'] : 'fa-info-circle';
        $badge = isset($options['badge']) ? trim((string) $options['badge']) : '';
        $title = isset($options['title']) && $options['title'] !== '' ? (string) $options['title'] : '页面提示';
        $message = isset($options['message']) ? (string) $options['message'] : '';
        $richHtml = isset($options['html']) ? (string) $options['html'] : '';
        $tips = isset($options['tips']) && is_array($options['tips']) ? $options['tips'] : [];
        $compact = !empty($options['compact']);
        $brandIcon = trim((string) App::setting('site_icon', 'fa-cloud'));
        if ($brandIcon === '') {
            $brandIcon = 'fa-cloud';
        }

        $rawActions = isset($options['actions']) && is_array($options['actions']) ? $options['actions'] : [
            [
                'label' => '返回上一页',
                'href' => 'javascript:history.back()',
                'icon' => 'fa-arrow-left',
                'variant' => 'secondary',
            ],
            [
                'label' => '返回首页',
                'href' => $basePath,
                'icon' => 'fa-home',
                'variant' => 'primary',
            ],
        ];
        $actions = [];
        foreach ($rawActions as $action) {
            $variant = (string) ($action['variant'] ?? 'secondary');
            $btnClass = 'cb-btn cb-btn-alt-secondary';
            if ($variant === 'primary') {
                $btnClass = 'cb-btn cb-btn-primary';
            } elseif ($variant === 'alt-primary') {
                $btnClass = 'cb-btn cb-btn-alt-primary';
            }
            $actions[] = [
                'class' => $btnClass,
                'href' => isset($action['href']) ? (string) $action['href'] : $basePath,
                'icon' => isset($action['icon']) ? (string) $action['icon'] : '',
                'label' => isset($action['label']) ? (string) $action['label'] : '返回',
            ];
        }

        $bodyClass = $compact ? 'is-status is-status-compact' : 'is-status';
        $pageTitle = $title . ' - ' . $siteTitleRaw;
        View::render('errors/status', [
            'basePath' => $basePath,
            'siteTitleRaw' => $siteTitleRaw,
            'brandMain' => $brandMain,
            'brandAccent' => $brandAccent,
            'brandIcon' => $brandIcon,
            'boxClass' => $boxClass,
            'badgeClass' => $badgeClass,
            'icon' => $icon,
            'badge' => $badge,
            'title' => $title,
            'message' => $message,
            'richHtml' => $richHtml,
            'tips' => $tips,
            'actions' => $actions,
            'compact' => $compact,
            'bodyClass' => $bodyClass,
            'pageTitle' => $pageTitle,
        ]);
        exit;
    }
}
