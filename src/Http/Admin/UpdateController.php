<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class UpdateController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $title = '系统更新';
        $csrf = $this->ctx->csrf()->token();
        $act = $request->inputString('act', 'check');
        $isPost = $request->isPost();
        $service = $this->ctx->services()->admin()->updateAdmin();

        if (!$service->isZipAvailable()) {
            return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/update', [
                'title' => $title,
                'pageCss' => ['admin/settings.css'],
                'csrf' => $csrf,
                'zipMissing' => true,
            ]));
        }

        if ($act === 'do_migrate' || $act === 'do_update') {
            if (!$request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
                return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/update', [
                    'title' => $title,
                    'pageCss' => ['admin/settings.css'],
                    'csrf' => $csrf,
                    'zipMissing' => false,
                ]), 403);
            }
            $shared = [
                'title' => $title,
                'conf' => $conf,
                'currentPage' => 'set',
                'currentMode' => 'update',
                'settingsActive' => 'active',
                'pageCss' => ['admin/settings.css'],
                'pageJs' => [],
                'cdnCss' => [],
                'cdnJs' => [],
                'bodyClassExtra' => '',
                'csrfToken' => $csrf,
            ];
            $isMigrate = $act === 'do_migrate';
            $writer = function () use ($service, $shared, $isMigrate): void {
                @ob_end_flush();
                @ob_implicit_flush(true);
                View::render('admin/layout/header', $shared);
                $run = static function () use ($service, $isMigrate): array {
                    $emit = static function (string $type, string $text): void {
                        View::render('admin/pages/partials/update_message', ['type' => $type, 'text' => $text]);
                        @flush();
                    };
                    if ($isMigrate) {
                        $service->runMigrations($emit);
                        return [
                            ['href' => './set.php?mode=update', 'label' => '返回系统更新', 'icon' => 'fa-arrow-left', 'class' => 'btn btn-primary'],
                            ['href' => './', 'label' => '返回首页', 'icon' => 'fa-home', 'class' => 'btn btn-secondary'],
                        ];
                    }
                    $service->runUpdate($emit);
                    return [
                        ['href' => './', 'label' => '返回首页', 'icon' => 'fa-home', 'class' => 'btn btn-primary'],
                        ['href' => './set.php?mode=update&refresh=1', 'label' => '重新检查', 'icon' => 'fa-refresh', 'class' => 'btn btn-secondary'],
                    ];
                };
                View::render('admin/pages/update_progress', [
                    'heading' => $isMigrate ? '数据库更新' : '系统更新',
                    'headingIcon' => $isMigrate ? 'fa-database' : 'fa-refresh',
                    'cardTitle' => $isMigrate ? '数据库更新进度' : '更新进度',
                    'cardIcon' => $isMigrate ? 'fa-cogs' : 'fa-download',
                    'showWarning' => !$isMigrate,
                    'run' => $run,
                ]);
                View::render('admin/layout/footer', $shared);
            };
            return Response::stream($writer, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        }

        $forceRefresh = $request->queryString('refresh') === '1';
        $data = $service->pageData($forceRefresh);
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/update', array_merge($data, [
            'title' => $title,
            'pageCss' => ['admin/settings.css'],
            'csrf' => $csrf,
            'zipMissing' => false,
        ])));
    }
}
