<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class UpdateController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $title = '系统更新';
        $csrf = Security::csrfToken();
        $act = $request->inputString('act', 'check');
        $isPost = $request->isPost();
        $submittedCsrf = $request->postString('csrf_token');
        $service = $this->ctx->services()->admin()->updateAdmin();

        if (!$service->isZipAvailable()) {
            return Response::html(View::htmlAdmin('admin/pages/update', [
                'title' => $title,
                'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
                'csrf' => $csrf,
                'zipMissing' => true,
            ]));
        }

        if ($act === 'do_migrate' || $act === 'do_update') {
            $shared = [
                'title' => $title,
                'conf' => $conf,
                'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
                'pageJs' => [],
                'cdnCss' => [],
                'cdnJs' => [],
                'bodyClassExtra' => '',
            ];
            $isMigrate = $act === 'do_migrate';
            $writer = function () use ($service, $csrf, $isPost, $submittedCsrf, $shared, $isMigrate): void {
                @ob_end_flush();
                @ob_implicit_flush(true);
                View::render('admin/layout/header', $shared);
                $run = static function () use ($service, $csrf, $isPost, $submittedCsrf, $isMigrate): array {
                    $emit = static function (string $type, string $text): void {
                        View::render('admin/pages/partials/update_message', ['type' => $type, 'text' => $text]);
                        @flush();
                    };
                    if ($isMigrate) {
                        $service->runMigrations($csrf, $emit, $isPost, $submittedCsrf);
                        return [
                            ['href' => './set.php?mode=update', 'label' => '返回系统更新', 'icon' => 'fa-arrow-left', 'class' => 'btn btn-primary'],
                            ['href' => './', 'label' => '返回首页', 'icon' => 'fa-home', 'class' => 'btn btn-secondary'],
                        ];
                    }
                    $service->runUpdate($csrf, $emit, $isPost, $submittedCsrf);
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
        return Response::html(View::htmlAdmin('admin/pages/update', array_merge($data, [
            'title' => $title,
            'pageCss' => ['admin-update.css', 'admin-pages/common.css'],
            'csrf' => $csrf,
            'zipMissing' => false,
        ])));
    }
}
