<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminAccountSaveInput;
use RainbowDrive\Admin\Input\AdminAnnouncementInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

final class SetController extends Controller
{
    public function handle(): Response
    {
        $mode = $this->ctx->request->queryString('mode', 'site');
        $controller = match ($mode) {
            'email' => SetEmailController::class,
            'storage' => SetStorController::class,
            'payment' => PaymentController::class,
            'recycle_cron' => RecycleCronController::class,
            'operations' => OperationsController::class,
            'update' => UpdateController::class,
            default => null,
        };
        if ($controller !== null) {
            return (new $controller($this->ctx))->handle();
        }
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $csrf = Security::csrfToken();
        $settings = $this->ctx->services()->admin()->settingsAdmin();
        $announcements = $this->ctx->services()->admin()->announcementAdmin();
        $mod = $settings->normalizeMod($mode);

        if ($mod === 'account' && $request->isPost() && $request->postString('do') === 'submit') {
            if (!Http::checkRefererHost() || !Security::csrfVerify()) {
                return $this->notice('请求验证失败，请刷新页面后重试！', false);
            }
            $result = $settings->saveAccount(AdminAccountSaveInput::fromRequest($request), $conf);
            return $this->notice((string) $result['msg'], !empty($result['ok']));
        }

        $extra = [];
        if ($mod === 'announcement') {
            if ($request->isPost() && $request->hasPost('do')) {
                if (!Http::checkRefererHost()) {
                    return Response::empty(403);
                }
                $do = $request->postString('do');
                if ($do === 'add' || $do === 'edit') {
                    $result = $announcements->save($do, AdminAnnouncementInput::fromRequest($request));
                    return $this->notice((string) $result['msg'], !empty($result['ok']));
                }
                if ($do === 'delete') {
                    $ok = $announcements->delete($request->postInt('id'));
                    return Response::json($ok ? ['code' => 0, 'msg' => '删除成功'] : ['code' => -1, 'msg' => '删除失败']);
                }
                if ($do === 'toggle') {
                    $ok = $announcements->toggle($request->postInt('id'), $request->postInt('status'));
                    return Response::json($ok ? ['code' => 0, 'msg' => '操作成功'] : ['code' => -1, 'msg' => '操作失败']);
                }
            }
            $action = $request->queryString('action', 'list');
            $editItem = null;
            if ($action === 'edit' && $request->hasQuery('id')) {
                $editItem = $announcements->find($request->queryInt('id'))?->toArray();
            }
            $announcementRows = [];
            foreach ($announcements->list() as $announcement) {
                $announcementRows[] = $announcement->toArray();
            }
            $extra = [
                'action' => $action,
                'announcements' => $announcementRows,
                'editItem' => $editItem,
            ];
        }

        $pageJs = ['admin-set.js'];
        if ($mod === 'announcement') {
            array_unshift($pageJs, 'admin-set-announcement.js');
        }
        if ($mod === 'iptype') {
            array_unshift($pageJs, 'admin-set-ip.js');
        }
        $data = array_merge([
            'title' => '系统设置',
            'pageCss' => ['admin-set.css', 'admin-pages/common.css'],
            'pageJs' => $pageJs,
            'csrf' => $csrf,
            'mod' => $mod,
            'currentTitle' => $settings->titleFor($mod),
        ], $settings->pageData($mod, $conf), $extra);
        return Response::html(View::htmlAdmin('admin/pages/set', $data));
    }

    private function notice(string $message, bool $ok): Response
    {
        return StatusPage::response([
            'code' => $ok ? 200 : 400,
            'badge' => $ok ? '成功' : '提示',
            'tone' => $ok ? 'success' : 'warning',
            'icon' => $ok ? 'fa-check-circle' : 'fa-exclamation-triangle',
            'title' => '提示信息',
            'message' => $message,
        ]);
    }
}
