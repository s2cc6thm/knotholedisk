<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\File\FileDelivery;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\FileRequestParser;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\StatusPage;

final class DownController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        [$hash] = FileRequestParser::resolve($this->ctx->request, true);
        $db = $this->ctx->db;
        $row = ($this->ctx->services()->file()->files())->findByHash($hash);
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
        $storedHash = (string) $row->hash;
        if (!$this->ctx->stor->exists($storedHash)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '源文件不存在',
                'message' => '存储空间中未找到该文件实体，可能已被清理。',
                'actions' => [
                    ['label' => '返回后台', 'href' => './file.php', 'icon' => 'fa-arrow-left', 'variant' => 'primary'],
                ],
            ]);
        }
        ($this->ctx->services()->file()->fileWrites())->incrementDownload(intval($row->id));
        return FileDelivery::output(
            $storedHash,
            (string) $row->type,
            intval($row->size),
            (string) $row->name,
            false,
            true,
            $this->ctx->conf,
            $this->ctx->stor,
            $this->ctx->request->header('Range')
        );
    }
}
