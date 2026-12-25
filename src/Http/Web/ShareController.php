<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\File\FileViewType;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Security\HtmlSanitizer;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;

final class ShareController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $shareKey = $request->queryString('key');
        $pwd = $request->queryString('pwd');

        if ($shareKey === '') {
            return StatusPage::response([
                'code' => 400,
                'badge' => '400',
                'tone' => 'warning',
                'icon' => 'fa-chain-broken',
                'title' => '分享链接无效',
                'message' => '缺少有效的分享标识，请检查链接是否完整。',
            ]);
        }

        $row = ($this->ctx->services()->file()->files())->findActiveByShareKey($shareKey);
        if ($row === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '分享文件不存在',
                'message' => '该分享链接已失效，或对应文件已被删除。',
            ]);
        }
        if ($row->isBlocked()) {
            return StatusPage::response([
                'code' => 403,
                'badge' => '403',
                'tone' => 'danger',
                'icon' => 'fa-ban',
                'title' => '文件已被屏蔽',
                'message' => '该文件因违规或安全原因已被管理员屏蔽，无法继续访问。',
            ]);
        }

        $isOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
        if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_NORMAL)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'warning',
                'icon' => 'fa-chain-broken',
                'title' => '分享链接已失效',
                'message' => '文件所有者已关闭该普通分享链接，或链接已超过有效期。',
            ]);
        }

        $needPwd = !empty($row->pwd) && !$isOwner;
        $sessionKey = 'share_pwd_' . $shareKey;
        if ($needPwd) {
            if ($pwd !== '') {
                $pwdVerified = FileAccessPolicy::verifyPassword($pwd, (string) $row->pwd);
                if ($pwdVerified) {
                    $this->ctx->session->set($sessionKey, true);
                }
            } else {
                $pwdVerified = $this->ctx->session->get($sessionKey) === true;
            }
        } else {
            $pwdVerified = true;
        }

        if ($pwdVerified) {
            FileSharePolicy::grantNormalAccess($row);
        }
        $payments = $this->ctx->services()->file()->filePayment();
        if ($pwdVerified && FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
            return Response::redirect('file_pay.php?hash=' . rawurlencode((string) $row->hash));
        }
        if ($pwdVerified && !$isOwner) {
            ($this->ctx->services()->file()->filePages())->incrementShareCount(intval($row->id));
        }
        if ($pwdVerified && $pwd !== '' && $needPwd) {
            return Response::redirect($this->ctx->siteUrl() . 'share.php?key=' . rawurlencode($shareKey));
        }

        $type = $row->type;
        $hash = $row->hash;
        $siteUrl = $this->ctx->siteUrl();
        $downUrl = 'down.php?hash=' . $hash;
        $viewUrl = 'view.php?hash=' . $hash . '.' . $type;
        $pwdParam = $pwdVerified && $pwd !== '' ? '&pwd=' . rawurlencode($pwd) : '';
        $downUrlFull = $siteUrl . $downUrl . $pwdParam;
        $viewUrlFull = $siteUrl . $viewUrl . $pwdParam;
        $viewType = FileFormatter::getViewType($type, $conf);
        $officeUrl = $viewType === FileViewType::OFFICE->value
            ? 'https://view.officeapps.live.com/op/view.aspx?src=' . rawurlencode($downUrlFull)
            : '';
        $shareNotice = $row->shareNotice;
        $shareNoticeHtml = $shareNotice !== '' ? HtmlSanitizer::sanitize($shareNotice) : '';

        return Response::html(View::htmlPage('pages/share', [
            'title' => '文件分享 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['share.css'],
            'shareKey' => $shareKey,
            'needPwd' => $needPwd,
            'pwdVerified' => $pwdVerified,
            'pwdError' => $needPwd && !$pwdVerified && $pwd !== '',
            'name' => $row->name,
            'type' => $type,
            'size' => $row->size,
            'sizeFormatted' => FileFormatter::sizeFormat($row->size),
            'addtime' => (string) ($row->addtime ?? ''),
            'count' => $row->count,
            'shareCount' => $row->shareCount,
            'block' => $row->block,
            'viewType' => (string) $viewType,
            'fileIcon' => FileFormatter::typeToIcon($type, $conf),
            'fileTone' => FileFormatter::fileTypeTone($type),
            'shareNoticeHtml' => $shareNoticeHtml,
            'downUrlFull' => $downUrlFull,
            'viewUrlFull' => $viewUrlFull,
            'officeUrl' => $officeUrl,
        ]));
    }
}
