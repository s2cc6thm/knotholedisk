<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\File\FileViewType;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Security\HtmlSanitizer;
use KnotholeDisk\Security\LoginRateLimiter;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;

final class ShareController extends Controller
{
    private const PASSWORD_RATE_LIMIT = 10;
    private const PASSWORD_RATE_WINDOW = 300;

    public function handle(): Response
    {
        $request = $this->ctx->request;
        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $shareKey = $request->queryString('key');
        if ($shareKey === '') {
            $shareKey = $request->postString('key');
        }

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

        $isOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid, $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''));
        if (!$isOwner && !FileSharePolicy::isAccessAllowed($row, false, FileSharePolicy::CHANNEL_NORMAL, $this->ctx->session)) {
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
        $pwdError = false;
        $pwdLocked = false;
        if ($needPwd) {
            $unlocked = FileAccessPolicy::isPasswordUnlocked($row, $this->ctx->session);
            $isPostPwd = $request->isPost() && $request->hasPost('pwd');
            $pwd = $isPostPwd
                ? $request->postString('pwd')
                : ($request->hasQuery('pwd') ? $request->queryString('pwd') : '');
            if (!$unlocked && $pwd !== '') {
                if ($isPostPwd && !$this->ctx->csrf()->verifyRequest()) {
                    $pwdError = true;
                } else {
                    $scope = 'share_pwd:' . $shareKey;
                    $ip = $this->ctx->clientIp();
                    if (!LoginRateLimiter::isAllowed($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW)) {
                        $pwdLocked = true;
                    } elseif (FileAccessPolicy::verifyPassword($pwd, (string) $row->pwd)) {
                        LoginRateLimiter::reset($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
                        FileAccessPolicy::grantPasswordUnlock($row, $this->ctx->session);
                        $unlocked = true;
                    } else {
                        LoginRateLimiter::recordFailure($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
                        $pwdError = true;
                    }
                }
            }
            $pwdVerified = $unlocked;
        } else {
            $pwd = '';
            $pwdVerified = true;
        }

        if ($pwdVerified) {
            FileSharePolicy::grantNormalAccess($row, $this->ctx->session);
        }
        $payments = $this->ctx->services()->file()->filePayment();
        if ($pwdVerified && FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
            return Response::redirect('pay/file_pay.php?hash=' . rawurlencode((string) $row->hash));
        }
        if ($pwdVerified && !$isOwner) {
            ($this->ctx->services()->file()->filePages())->incrementShareCount(intval($row->id));
        }
        if ($pwdVerified && $pwd !== '') {
            return Response::redirect($this->ctx->siteUrl() . 'share.php?key=' . rawurlencode($shareKey));
        }

        $type = $row->type;
        $hash = $row->hash;
        $siteUrl = $this->ctx->siteUrl();
        $downUrl = 'down.php?hash=' . $hash;
        $viewUrl = 'view.php?hash=' . $hash . '.' . $type;
        $downUrlFull = $siteUrl . $downUrl;
        $viewUrlFull = $siteUrl . $viewUrl;
        $viewType = FileFormatter::getViewType($type, $conf);
        $officeUrl = $viewType === FileViewType::OFFICE->value
            ? 'https://view.officeapps.live.com/op/view.aspx?src=' . rawurlencode($downUrlFull)
            : '';
        $shareNotice = $row->shareNotice;
        $shareNoticeHtml = $shareNotice !== '' ? HtmlSanitizer::sanitize($shareNotice) : '';

        return Response::html(View::htmlPageForContext($this->ctx, 'pages/share', [
            'title' => '文件分享 - ' . (string) ($conf['title'] ?? ''),
            'pageCss' => ['share.css'],
            'shareKey' => $shareKey,
            'needPwd' => $needPwd,
            'pwdVerified' => $pwdVerified,
            'pwdError' => $pwdError,
            'pwdLocked' => $pwdLocked,
            'csrfToken' => $this->ctx->csrf()->token(),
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
