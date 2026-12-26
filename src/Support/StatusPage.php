<?php

declare(strict_types=1);

namespace KnotholeDisk\Support;

use KnotholeDisk\Core\App;
use KnotholeDisk\Http\Response;

final class StatusPage
{
    public static function basePath(): string
    {
        return SitePath::basePath();
    }

    public static function response(array $options = []): Response
    {
        $httpCode = isset($options['code']) ? (int) $options['code'] : 200;
        if ($httpCode < 100 || $httpCode >= 600) {
            $httpCode = 200;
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
        $redirect = isset($options['redirect']) ? trim((string) $options['redirect']) : '';
        $redirectDelay = isset($options['redirectDelay']) ? max(0, (int) $options['redirectDelay']) : 3;
        $brandIcon = trim((string) App::setting('site_icon', 'fa-cloud'));
        if ($brandIcon === '') {
            $brandIcon = 'fa-cloud';
        }

        $rawActions = isset($options['actions']) && is_array($options['actions']) ? $options['actions'] : [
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
                'href' => self::safeHref(isset($action['href']) ? (string) $action['href'] : '', $basePath),
                'icon' => isset($action['icon']) ? (string) $action['icon'] : '',
                'label' => isset($action['label']) ? (string) $action['label'] : '返回',
            ];
        }

        $bodyClass = $compact ? 'is-status is-status-compact' : 'is-status';
        $pageTitle = $title . ' - ' . $siteTitleRaw;
        $html = View::capture('errors/status', [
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
            'redirect' => $redirect,
            'redirectDelay' => $redirectDelay,
            'bodyClass' => $bodyClass,
            'pageTitle' => $pageTitle,
        ]);
        return Response::html($html, $httpCode);
    }
    private static function safeHref(string $href, string $fallback): string
    {
        $trimmed = trim($href);
        if ($trimmed === '') {
            return $fallback;
        }
        $normalized = strtolower((string) preg_replace('/[\x00-\x20]+/', '', $trimmed));
        if (str_starts_with($normalized, 'javascript:')) {
            return $fallback;
        }
        return $trimmed;
    }

}
