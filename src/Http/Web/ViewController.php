<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\SitePath;
use KnotholeDisk\Support\View;
use KnotholeDisk\User\TrafficAccessType;

final class ViewController extends AbstractFileStreamController
{
    protected function isView(): bool
    {
        return true;
    }

    protected function accessType(): TrafficAccessType
    {
        return TrafficAccessType::PREVIEW;
    }

    protected function anomalyAction(): string
    {
        return 'preview';
    }

    protected function baseHeaders(): array
    {
        return [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, HEAD, OPTIONS',
            'Access-Control-Allow-Headers' => 'Range',
            'Access-Control-Expose-Headers' => 'Content-Length, Content-Range',
        ];
    }

    protected function optionsHeaders(): array
    {
        return [];
    }

    protected function blockedResponse(): Response
    {
        return $this->gifResponse();
    }

    protected function notFoundResponse(): Response
    {
        return Response::text('File not found', 404);
    }

    protected function passwordGateResponse(string $hash, ?string $pwd): Response
    {
        $html = View::capture('common/file_password_gate', [
            'title' => '请输入密码查看文件',
            'heading' => '文件已加密',
            'subtitle' => '请输入访问密码以查看文件',
            'buttonText' => '验证密码',
            'method' => 'get',
            'action' => '',
            'hiddenFields' => ['hash' => $hash],
            'showError' => $pwd !== null,
            'assetPrefix' => SitePath::assetPrefix(),
        ]);
        return Response::html($html, 403);
    }

    protected function trafficFailureResponse(string $message): Response
    {
        return $this->gifResponse();
    }

    private function gifResponse(): Response
    {
        $path = ROOT . 'assets/img/block.gif';
        return Response::stream(
            static function () use ($path): void {
                readfile($path);
            },
            200,
            ['Content-Type' => FileFormatter::minetype('gif')]
        );
    }
}
