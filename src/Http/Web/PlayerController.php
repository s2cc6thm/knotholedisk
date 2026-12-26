<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class PlayerController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $hash = $request->queryString('hash');
        if ($hash === '') {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-play-circle-o',
                'title' => '播放地址无效',
                'message' => '缺少有效的文件标识，无法加载播放器。',
                'compact' => true,
                'actions' => [],
            ]);
        }

        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $row = ($this->ctx->services()->file()->files())->findActiveByHash($hash);
        if ($row === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在或已被删除',
                'message' => '该媒体文件已被移除或链接已失效。',
                'compact' => true,
                'actions' => [],
            ]);
        }
        if ($row->isBlocked()) {
            return StatusPage::response([
                'code' => 403,
                'badge' => '403',
                'tone' => 'danger',
                'icon' => 'fa-ban',
                'title' => '文件已被屏蔽',
                'message' => '该媒体文件已被管理员冻结，无法播放。',
                'compact' => true,
                'actions' => [],
            ]);
        }
        $isOwner = $isLoggedIn && $uid === intval($row->uid);
        if (!FileSharePolicy::isAccessAllowed($row, $isOwner, 'direct', $this->ctx->session)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'warning',
                'icon' => 'fa-chain-broken',
                'title' => '直链已关闭或已失效',
                'message' => '文件所有者已关闭该外链访问权限。',
                'compact' => true,
                'actions' => [],
            ]);
        }
        $payments = $this->ctx->services()->file()->filePayment();
        if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
            return Response::redirect('pay/file_pay.php?hash=' . rawurlencode((string) $row->hash));
        }

        $type = (string) $row->type;
        $lastTime = isset($row->lasttime) ? strtotime((string) $row->lasttime) : time();
        $viewUrl = $this->ctx->siteUrl() . 'view.php?hash=' . $row->hash . '.' . $type . '&v=' . $lastTime;
        $pwd = $request->queryString('pwd');
        if ($pwd !== '') {
            $viewUrl .= '&pwd=' . rawurlencode($pwd);
        }
        $viewType = FileFormatter::getViewType($type, $conf);
        if ($viewType === 'audio') {
            $title = '音乐播放器 - ' . (string) ($conf['title'] ?? '');
        } elseif ($viewType === 'video') {
            $title = '视频播放器 - ' . (string) ($conf['title'] ?? '');
        } else {
            return StatusPage::response([
                'code' => 415,
                'badge' => '415',
                'tone' => 'warning',
                'icon' => 'fa-play-circle-o',
                'title' => '不支持在线播放',
                'message' => '当前文件格式不支持音视频播放器预览。',
                'compact' => true,
                'actions' => [],
            ]);
        }

        $plug = '';
        if ($viewType === 'video') {
            if ($type === 'm3u8') {
                $plug = 'hls.js';
            } elseif ($type === 'flv' || $type === 'f4v') {
                $plug = 'flv.js';
            }
        }

        return Response::html(View::capture('pages/player', [
            'title' => $title,
            'viewType' => $viewType,
            'name' => (string) $row->name,
            'type' => $type,
            'url' => $viewUrl,
            'plug' => $plug,
            'cover' => 'assets/img/music.png',
        ]));
    }
}
