<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\File\FileAccessPolicy;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FilePagePresenter;
use RainbowDrive\File\FilePaymentPolicy;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FileSharePolicy;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\StatusPage;
use RainbowDrive\Support\View;
use RainbowDrive\User\QuotaCheckResult;
use RainbowDrive\User\QuotaResource;

final class FileController extends Controller
{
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

        if ($isLoggedIn && $row->uid === 0 && FileAccessPolicy::canClaimGuestFile($row)) {
            if ($pageRepo->claimGuestFile($row->id, $uid)) {
                $services->user()->quota()->recalculateStorageUsed($uid);
                $row = FileRecord::fromRow(array_merge($row->toRow(), ['uid' => $uid, 'guest_token' => null]));
            }
        }

        $isShareOwner = FileAccessPolicy::ownsRecent($row, $isLoggedIn, $uid);
        if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT)) {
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
            return Response::redirect('file_pay.php?hash=' . rawurlencode($row->hash));
        }

        if ($row->hasPassword() && !$isShareOwner && !$this->passwordAccepted($hash)) {
            return Response::html(View::htmlPage('pages/file', [
                'title' => '文件查看 - ' . (string) ($conf['title'] ?? ''),
                'pageCss' => ['file.css'],
                'showPasswordGate' => true,
                'pwdError' => $request->hasPost('pwd') || $request->hasQuery('pwd'),
                'hash' => $row->hash,
            ]));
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
            Security::csrfToken()
        );
        return Response::html(View::htmlPage('pages/file', $data));
    }

    private function passwordAccepted(string $hash): bool
    {
        $request = $this->ctx->request;
        $input = $request->hasPost('pwd') ? $request->postString('pwd') : $request->queryString('pwd');
        if ($input === '') {
            return false;
        }
        $row = $this->ctx->services()->file()->files()->findActiveByHash($hash);
        return $row !== null && FileAccessPolicy::verifyPassword($input, (string) $row->pwd);
    }
}
