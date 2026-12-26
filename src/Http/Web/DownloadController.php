<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\SitePath;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\TrafficAccessType;

final class DownloadController extends AbstractFileStreamController
{
    protected function isView(): bool
    {
        return false;
    }

    protected function accessType(): TrafficAccessType
    {
        return TrafficAccessType::DOWNLOAD;
    }

    protected function anomalyAction(): string
    {
        return '';
    }

    protected function blockedResponse(): Response
    {
        return Response::text('File is blocked!');
    }

    protected function notFoundResponse(): Response
    {
        return Response::text('404 Not Found', 404);
    }

    protected function passwordGateResponse(string $hash, ?string $pwd): Response
    {
        return Response::html(View::capture('common/file_password_gate', [
            'title' => '请输入密码下载文件',
            'heading' => '文件已加密',
            'subtitle' => '请输入访问密码以下载文件',
            'buttonText' => '验证密码',
            'method' => 'get',
            'action' => '',
            'hiddenFields' => ['hash' => $hash],
            'showError' => $pwd !== null,
            'assetPrefix' => SitePath::assetPrefix(),
        ]));
    }

    protected function trafficFailureResponse(string $message): Response
    {
        return Response::text($message, 403);
    }
}
