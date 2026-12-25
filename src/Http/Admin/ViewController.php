<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\FileRequestParser;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\SitePath;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

final class ViewController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        [$hash] = FileRequestParser::resolve($this->ctx->request, true);
        $db = $this->ctx->db;
        $file = ($this->ctx->services()->file()->files())->findByHash($hash);
        if ($file === null || !$this->ctx->stor->exists($file->hash)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在',
                'message' => '该文件可能已被删除或存储实体已丢失。',
                'actions' => [
                    ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                ],
            ]);
        }
        $scheme = Http::isHttps() ? 'https://' : 'http://';
        $baseUrl = rtrim($scheme . (string) $this->ctx->request->server('HTTP_HOST', ''), '/') . SitePath::basePath();
        $service = $this->ctx->services()->file()->fileAdminView();
        $data = $service->viewData($hash, $baseUrl);
        if (!is_array($data)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在',
                'message' => '该文件可能已被删除或存储实体已丢失。',
                'actions' => [
                    ['label' => '返回文件管理', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                ],
            ]);
        }
        $rowData = is_array($data['row'] ?? null) ? $data['row'] : [];
        return Response::html(View::capture('admin/pages/view', array_merge($data, [
            'title' => '文件详情 - ' . (string) ($rowData['name'] ?? ''),
            'assetPrefix' => '../assets/',
        ])));
    }
}
