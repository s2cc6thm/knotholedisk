<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use KnotholeDisk\User\QuotaCheckResult;

final class FilePagePresenter
{

    public function __construct(private array $conf)
    {
    }

    public function build(
        FileRecord $row,
        QuotaCheckResult $quotaOwner,
        bool $isLoggedIn,
        bool $isOwner,
        bool $isShareOwner,
        string $siteUrl,
        string $csrfToken
    ): array {
        $conf = $this->conf;
        $name = $row->name;
        $type = $row->type;
        $hashValue = $row->hash;
        $block = $row->block;
        $hide = $row->hide;
        $isPaid = FilePaymentPolicy::isRequired($row);
        $payPrice = number_format($row->payPrice, 2, '.', '');
        $downurl = 'down.php?hash=' . $hashValue;
        $viewurl = 'view.php?hash=' . $hashValue . '.' . $type;
        $lastTime = !empty($row->lasttime) ? strtotime((string) $row->lasttime) : time();
        if ($lastTime === false) {
            $lastTime = time();
        }
        $query = 'v=' . $lastTime;
        $downurlAll = $siteUrl . $downurl . '&' . $query;
        $viewurlAll = $siteUrl . $viewurl . '&' . $query;
        $directShareEnabled = FileSharePolicy::isDirectEnabled($row);
        $normalShareEnabled = FileSharePolicy::isNormalEnabled($row);
        $shareLink = ($normalShareEnabled && $row->shareKey !== null) ? $siteUrl . 'share.php?key=' . $row->shareKey : '';
        $thisUrl = $normalShareEnabled ? $shareLink : ($directShareEnabled ? $downurlAll : '');
        $viewType = FileFormatter::getViewType($type, $conf);
        $typeIcon = FileFormatter::typeToIcon($type, $conf);
        $textPreview = null;
        if ($viewType === FileViewType::TEXT->value) {
            $textPreview = [
                'url' => $viewurl . '&' . $query,
                'size' => $row->size,
                'sizeText' => FileFormatter::sizeFormat($row->size),
                'maxBytes' => FileFormatter::MAX_TEXT_PREVIEW_BYTES,
                'available' => $row->size <= FileFormatter::MAX_TEXT_PREVIEW_BYTES,
            ];
        }

        [$viewer, $htmlCode, $htmlCode2, $ubbCode, $officeUrl] = $this->buildViewer($viewType, $type, $name, $hashValue, $downurlAll, $viewurlAll, $siteUrl);
        if (!$directShareEnabled) {
            $htmlCode = '';
            $htmlCode2 = '';
            $ubbCode = '';
            $officeUrl = '';
        }
        $playerEnabled = $viewType === FileViewType::AUDIO->value || ($viewType === FileViewType::VIDEO->value && $block === 0);
        [$cdnJs, $cdnCss, $pageJs, $plug] = $this->buildAssets($viewType, $type, $block, $playerEnabled);
        $playerConfig = $playerEnabled
            ? [
                'viewType' => (string) $viewType,
                'name' => $name,
                'url' => $viewurlAll,
                'plug' => $plug,
                'cover' => 'assets/img/music.png',
            ]
            : null;

        return [
            'title' => $viewer['title'],
            'pageCss' => ['file.css'],
            'pageJs' => $pageJs,
            'cdnJs' => $cdnJs,
            'cdnCss' => $cdnCss,
            'showPasswordGate' => false,
            'csrfToken' => $csrfToken,
            'row' => [
                'id' => $row->id,
                'hash' => $hashValue,
                'name' => $name,
                'type' => $type,
                'size' => $row->size,
                'size_text' => FileFormatter::sizeFormat($row->size),
                'addtime' => (string) ($row->addtime ?? ''),
                'count' => $row->count,
                'ip_masked' => (string) preg_replace('/\d+$/', '*', $row->ip),
                'block' => $block,
                'hide' => $hide,
                'type_icon' => $typeIcon,
            ],
            'viewer' => $viewer,
            'downloadUrl' => $downurl,
            'viewUrl' => $viewurl,
            'downUrlAll' => $downurlAll,
            'viewUrlAll' => $viewurlAll,
            'shareUrl' => $shareLink,
            'thisUrl' => $thisUrl,
            'directShareEnabled' => $directShareEnabled,
            'normalShareEnabled' => $normalShareEnabled,
            'isMine' => $isShareOwner,
            'isOwner' => $isOwner,
            'isLoggedIn' => $isLoggedIn,
            'textPreview' => $textPreview,
            'isQuotaExceeded' => $isOwner ? false : !$quotaOwner->isAllowed(),
            'isQuotaExceededPublic' => !$quotaOwner->isAllowed(),
            'quotaMessage' => $quotaOwner->message,
            'isPaid' => $isPaid,
            'payPrice' => $payPrice,
            'htmlCode' => $htmlCode,
            'htmlCode2' => $htmlCode2,
            'ubbCode' => $ubbCode,
            'officeUrl' => $officeUrl,
            'playerConfig' => $playerConfig,
            'managerReturnUrl' => $isLoggedIn ? 'user/disk.php' : 'guest.php',
            'ggFile' => (string) ($conf['file_notice'] ?? ''),
        ];
    }

    private function buildViewer(
        string|false $viewType,
        string $type,
        string $name,
        string $hashValue,
        string $downurlAll,
        string $viewurlAll,
        string $siteUrl
    ): array {
        $fileType = 0;
        $viewerTitle = '文件查看';
        $viewerIcon = 'fa-file-o';
        $htmlCode = '';
        $htmlCode2 = '';
        $ubbCode = '';
        $officeUrl = '';
        if ($viewType === FileViewType::IMAGE->value) {
            $fileType = 1;
            $viewerTitle = '图片查看器';
            $viewerIcon = 'fa-picture-o';
            $htmlCode = '<img src="' . $viewurlAll . '"/>';
            $ubbCode = '[img]' . $viewurlAll . '[/img]';
        } elseif ($viewType === FileViewType::AUDIO->value) {
            $fileType = 2;
            $viewerTitle = '音乐播放器';
            $viewerIcon = 'fa-music';
            $htmlCode = '<audio id="bgmMusic" src="' . $viewurlAll . '" autoplay="autoplay" loop="loop" preload="auto"></audio>';
            $htmlCode2 = '<iframe src="' . $siteUrl . 'player.php?hash=' . $hashValue . '" width="407" scrolling="no" frameborder="0" height="70"></iframe>';
            $ubbCode = '[audio=X]' . $viewurlAll . '[/audio]';
        } elseif ($viewType === FileViewType::VIDEO->value) {
            $fileType = 3;
            $viewerTitle = '视频播放器';
            $viewerIcon = 'fa-video-camera';
            $htmlCode = '<video id="movies" src="' . $viewurlAll . '" autobuffer="true" controls="" width="100%"></video>';
            $htmlCode2 = '<iframe src="' . $siteUrl . 'player.php?hash=' . $hashValue . '" width="800" height="500" scrolling="no" frameborder="0"></iframe>';
            $ubbCode = '[movie=320*180]' . $viewurlAll . '[/movie]';
        } elseif ($viewType === FileViewType::TEXT->value) {
            $fileType = 4;
            $viewerTitle = '文本预览';
            $viewerIcon = 'fa-file-text-o';
            $htmlCode = '<a href="' . $downurlAll . '" target="_blank">' . $name . '</a>';
            $ubbCode = '[url=' . $downurlAll . ']' . $name . '[/url]';
        } else {
            $htmlCode = '<a href="' . $downurlAll . '" target="_blank">' . $name . '</a>';
            $ubbCode = '[url=' . $downurlAll . ']' . $name . '[/url]';
            if ($viewType === FileViewType::OFFICE->value) {
                $officeUrl = 'https://view.officeapps.live.com/op/view.aspx?src=' . rawurlencode($downurlAll);
            }
        }
        return [[
            'title' => $viewerTitle,
            'icon' => $viewerIcon,
            'fileType' => $fileType,
            'viewType' => (string) $viewType,
        ], $htmlCode, $htmlCode2, $ubbCode, $officeUrl];
    }

    private function buildAssets(string|false $viewType, string $type, int $block, bool $playerEnabled): array
    {
        $plug = '';
        $cdnJs = ['layer_js', 'clipboard_js'];
        $cdnCss = [];
        if ($viewType === FileViewType::AUDIO->value) {
            $cdnJs[] = 'aplayer_js';
            $cdnCss[] = 'aplayer_css';
        }
        if ($viewType === FileViewType::VIDEO->value && $block === 0) {
            if ($type === 'm3u8') {
                $plug = 'hls.js';
                $cdnJs[] = 'hls_js';
            } elseif ($type === 'flv' || $type === 'f4v') {
                $plug = 'flv.js';
                $cdnJs[] = 'flv_js';
            }
        }
        $pageJs = ['qrcode.min.js'];
        if ($playerEnabled) {
            $pageJs[] = 'player.js';
        }
        $pageJs[] = 'folder-selector.js';
        $pageJs[] = 'file.js';
        return [$cdnJs, $cdnCss, $pageJs, $plug];
    }
}
