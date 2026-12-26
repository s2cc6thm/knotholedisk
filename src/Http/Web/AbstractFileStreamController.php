<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use Throwable;
use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePasswordService;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\FileSharePolicy;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\FileRequestParser;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Storage\StorageFactory;
use KnotholeDisk\User\TrafficAccessType;

abstract class AbstractFileStreamController extends Controller
{
    abstract protected function isView(): bool;

    abstract protected function accessType(): TrafficAccessType;

    abstract protected function anomalyAction(): string;

    abstract protected function blockedResponse(): Response;

    abstract protected function notFoundResponse(): Response;

    abstract protected function passwordGateResponse(string $hash, ?string $pwd): Response;

    abstract protected function trafficFailureResponse(string $message): Response;

    protected function baseHeaders(): array
    {
        return [];
    }

    protected function optionsHeaders(): array
    {
        return ['Allow' => 'GET, HEAD, OPTIONS'];
    }

    public function handle(): Response
    {
        $request = $this->ctx->request;
        [$hash, $pwd] = FileRequestParser::resolve($request, $this->isView());
        if ($hash === '') {
            return $this->notFoundResponse();
        }

        $db = $this->ctx->db;
        $conf = $this->ctx->conf;
        $row = ($this->ctx->services()->file()->files())->findActiveByHash($hash);
        if ($row === null) {
            return $this->notFoundResponse();
        }
        if ($row->isBlocked()) {
            return $this->blockedResponse();
        }

        $isShareOwner = FileAccessPolicy::ownsRecent($row, $this->ctx->isLoggedIn(), $this->ctx->uid(), $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''));
        if (!FileSharePolicy::isAccessAllowed($row, $isShareOwner, FileSharePolicy::CHANNEL_DIRECT, $this->ctx->session)) {
            return $this->notFoundResponse();
        }
        if ($row->hasPassword() && !$isShareOwner) {
            $unlocked = FileAccessPolicy::isPasswordUnlocked($row, $this->ctx->session);
            if (!$unlocked) {
                if ($pwd === null || !FilePasswordService::verify($pwd, (string) $row->pwd)) {
                    return $this->passwordGateResponse($hash, $pwd);
                }
                FileAccessPolicy::grantPasswordUnlock($row, $this->ctx->session);
            }
        }

        $payments = $this->ctx->services()->file()->filePayment();
        if (FilePaymentPolicy::isRequired($row) && !$payments->hasAccess($row, $this->ctx->uid())) {
            return Response::redirect('pay/file_pay.php?hash=' . rawurlencode($row->hash));
        }

        $stor = $this->ctx->stor;
        $storedHash = $row->hash;
        if (!$stor->exists($storedHash)) {
            return $this->notFoundResponse();
        }
        if ($this->isView() && !FileFormatter::isView($row->type, $conf)) {
            return Response::text('File type not supported for preview', 415);
        }
        if ($this->isView() && $row->size > FileFormatter::MAX_TEXT_PREVIEW_BYTES && FileFormatter::isTextPreviewable($row->type)) {
            return Response::text('文件过大，暂不支持在线预览，请下载后查看', 413);
        }

        $headers = $this->baseHeaders();
        if ($request->method === 'OPTIONS') {
            return Response::empty(204, array_merge($headers, $this->optionsHeaders()));
        }
        if ($request->method === 'HEAD') {
            $head = array_merge($headers, [
                'Content-Type' => FileFormatter::previewMime($row->type),
                'Content-Length' => (string) $row->size,
            ]);
            if ($this->isView() && FileFormatter::isTextPreviewable($row->type)) {
                $head['X-Content-Type-Options'] = 'nosniff';
            }
            if (StorageFactory::isRangeSupported($conf)) {
                $head['Accept-Ranges'] = 'bytes';
            }
            return Response::empty(200, $head);
        }

        $ownerUid = $row->uid;
        $isOwner = $this->ctx->isLoggedIn() && $ownerUid > 0 && $this->ctx->uid() === $ownerUid;
        $rangeHeader = $request->header('Range');
        $range = FileDelivery::getFileRange($row->size, $rangeHeader);
        $trafficSize = is_array($range) ? ($range[1] - $range[0] + 1) : $row->size;
        $guard = $this->ctx->services()->file()->fileTrafficGuard();
        $charged = false;
        $logId = 0;

        if (!$isOwner && !$this->ctx->isAdmin()) {
            $quota = $guard->checkOwnerQuota($ownerUid, $trafficSize);
            if (!$quota->isAllowed()) {
                return $this->trafficFailureResponse($quota->message !== '' ? $quota->message : '流量配额不足');
            }
            $anomalyResponse = $guard->enforceVisitorAnomalyPolicy($row, $ownerUid, $this->ctx->uid(), $this->ctx->clientIp(), $this->anomalyAction());
            if ($anomalyResponse !== null) {
                return $anomalyResponse;
            }
            $charge = $guard->chargeAndLog(
                $row,
                $storedHash,
                $ownerUid,
                $this->ctx->uid(),
                $this->ctx->clientIp(),
                $this->accessType(),
                $trafficSize,
                $range
            );
            if (!$charge['ok']) {
                return $this->trafficFailureResponse((string) $charge['msg']);
            }
            $charged = $charge['charged'];
            $logId = $charge['log_id'];
        }

        ($this->ctx->services()->file()->fileWrites())->incrementDownload($row->id);
        try {
            $response = FileDelivery::output(
                $storedHash,
                $row->type,
                $row->size,
                $row->name,
                $this->isView(),
                $this->ctx->isAdmin(),
                $conf,
                $stor,
                $rangeHeader
            );
            if ($this->isView() && FileFormatter::isTextPreviewable($row->type)) {
                $response = $response
                    ->withHeader('Content-Type', FileFormatter::previewMime($row->type))
                    ->withHeader('X-Content-Type-Options', 'nosniff');
            }
            return $response;
        } catch (Throwable $e) {
            $guard->refundIfCharged($ownerUid, $trafficSize, $charged, $logId);
            throw $e;
        }
    }
}
