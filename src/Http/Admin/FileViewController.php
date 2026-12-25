<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileViewType;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\SitePath;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

final class FileViewController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $id = $this->ctx->request->queryInt('id');
        $row = $id > 0 ? ($this->ctx->services()->file()->fileAdminView())->findAnyById($id) : null;
        if ($row === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在',
                'message' => '未找到对应的文件记录，可能已被删除。',
                'actions' => [
                    ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                ],
            ]);
        }
        $name = $row->name;
        $type = $row->type;
        $hash = $row->hash;
        $viewType = FileFormatter::getViewType($type, $conf);
        if (!in_array($viewType, [FileViewType::IMAGE->value, FileViewType::AUDIO->value, FileViewType::VIDEO->value], true)) {
            return StatusPage::response([
                'code' => 415,
                'badge' => '415',
                'tone' => 'warning',
                'icon' => 'fa-file-o',
                'title' => '不支持预览',
                'message' => '当前文件类型不支持在线预览。',
                'actions' => [
                    ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                ],
            ]);
        }
        $scheme = Http::isHttps() ? 'https://' : 'http://';
        $baseUrl = rtrim($scheme . (string) $this->ctx->request->server('HTTP_HOST', ''), '/') . SitePath::basePath();
        $viewUrl = $baseUrl . 'view.php?hash=' . $hash . '.' . $type;
        $plug = '';
        if ($viewType === FileViewType::VIDEO->value) {
            if ($type === 'm3u8') {
                $plug = 'hls.js';
            } elseif ($type === 'flv' || $type === 'f4v') {
                $plug = 'flv.js';
            }
        }
        return Response::html(View::capture('admin/pages/file-view', [
            'title' => '文件预览 - ' . $name,
            'name' => $name,
            'type' => $type,
            'viewType' => $viewType,
            'viewUrl' => $viewUrl,
            'plug' => $plug,
            'assetPrefix' => '../assets/',
        ]));
    }
}
