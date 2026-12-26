<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FilePagePresenter;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Security\LoginRateLimiter;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\StatusPage;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\QuotaCheckResult;
use KnotholeDisk\User\QuotaResource;

final class FileController extends Controller
{
    private const PASSWORD_RATE_LIMIT = 10;
    private const PASSWORD_RATE_WINDOW = 300;

    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $uid = $this->ctx->uid();
        $isLoggedIn = $this->ctx->isLoggedIn();
        $hash = $request->queryString('hash');
        if ($hash === '') {
            return Response::redirect('./');
        }

        $services = $this->ctx->services();
        $pageRepo = $services->file()->filePages();
        $row = $services->file()->files()->findActiveByHash($hash);
        if ($row === null) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'primary',
                'icon' => 'fa-file-o',
                'title' => '文件不存在或已被删除',
                'message' => '未找到对应的文件记录，链接可能已失效或文件已被移除。',
            ]);
        }

        if ($isLoggedIn && $row->uid === 0 && FileAccessPolicy::canClaimGuestFile($row, $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''))) {
            if ($pageRepo->claimGuestFile($row->id, $uid)) {
                $services->user()->quota()->recalculateStorageUsed($uid);
                $row = FileRecord::fromRow(array_merge($row->toRow(), ['uid' => $uid, 'guest_token' => null]));
            }
        }

        $isShareOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid, $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''));
        if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT, $this->ctx->session)) {
            return StatusPage::response([
                'code' => 404,
                'badge' => '404',
                'tone' => 'warning',
                'icon' => 'fa-chain-broken',
                'title' => '分享链接已关闭或已失效',
                'message' => '文件所有者已关闭该访问链接，或分享已超过有效期。',
            ]);
        }

        $payments = $services->file()->filePayment();
        if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $uid)) {
            return Response::redirect('pay/file_pay.php?hash=' . rawurlencode($row->hash));
        }

        if ($row->hasPassword() && !$isShareOwner) {
            $gate = $this->handlePasswordGate($row);
            if ($gate instanceof Response) {
                return $gate;
            }
        }

        $ownerRow = $row->uid > 0 ? $pageRepo->findUserByUid($row->uid) : false;
        $quotaOwner = is_array($ownerRow)
            ? $services->user()->quota()->evaluateQuota($ownerRow, false, QuotaResource::TRAFFIC)
            : QuotaCheckResult::allowed();
        $isOwner = $isLoggedIn && $row->uid === $uid;

        if ($row->normalShareEnabled === 1 && $row->shareKey === null) {
            $shareKey = bin2hex(random_bytes(FileLimits::SHARE_KEY_BYTES));
            $pageRepo->updateFileShareKey($row->id, $shareKey);
            $row = FileRecord::fromRow(array_merge($row->toRow(), ['share_key' => $shareKey]));
        }

        $data = (new FilePagePresenter($conf))->build(
            $row,
            $quotaOwner,
            $isLoggedIn,
            $isOwner,
            $isShareOwner,
            $this->ctx->siteUrl(),
            $this->ctx->csrf()->token()
        );
        return Response::html(View::htmlPageForContext($this->ctx, 'pages/file', $data));
    }

    private function handlePasswordGate(FileRecord $row): ?Response
    {
        $session = $this->ctx->session;
        if (FileAccessPolicy::isPasswordUnlocked($row, $session)) {
            return null;
        }
        $request = $this->ctx->request;
        $isPost = $request->isPost() && $request->hasPost('pwd');
        $input = '';
        if ($isPost) {
            $input = $request->postString('pwd');
        } elseif ($request->hasQuery('pwd')) {
            $input = $request->queryString('pwd');
        }
        if ($input === '') {
            return $this->gateResponse($row);
        }
        if ($isPost && !$this->ctx->csrf()->verifyRequest()) {
            return $this->gateResponse($row, true);
        }
        $scope = 'file_pwd:' . $row->id;
        $ip = $this->ctx->clientIp();
        if (!LoginRateLimiter::isAllowed($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW)) {
            return $this->gateResponse($row, false, true);
        }
        if (!FileAccessPolicy::verifyPassword($input, (string) $row->pwd)) {
            LoginRateLimiter::recordFailure($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
            return $this->gateResponse($row, true);
        }
        LoginRateLimiter::reset($scope, $ip, self::PASSWORD_RATE_LIMIT, self::PASSWORD_RATE_WINDOW);
        FileAccessPolicy::grantPasswordUnlock($row, $session);
        return Response::redirect('file.php?hash=' . rawurlencode($row->hash));
    }

    private function gateResponse(FileRecord $row, bool $pwdError = false, bool $pwdLocked = false): Response
    {
        return Response::html(View::htmlPageForContext($this->ctx, 'pages/file', [
            'title' => '文件查看 - ' . (string) ($this->ctx->conf['title'] ?? ''),
            'pageCss' => ['file.css'],
            'showPasswordGate' => true,
            'pwdError' => $pwdError,
            'pwdLocked' => $pwdLocked,
            'hash' => $row->hash,
            'csrfToken' => $this->ctx->csrf()->token(),
        ]));
    }
}
