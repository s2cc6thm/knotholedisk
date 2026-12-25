<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Api\Manifest\ApiManifest;
use RainbowDrive\Billing\ShopFormatter;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class DocController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        $manifest = ApiManifest::all();
        $baseUrl = ShopFormatter::baseUrl();
        $apiEnabled = !empty($conf['api_open']) && (string) $conf['api_open'] === '1';
        $moduleActions = [];
        foreach ($manifest['actions'] as $actionName => $actionMeta) {
            $moduleActions[$actionMeta['module']][] = [$actionName, $actionMeta];
        }
        $moduleAvailable = [];
        foreach ($manifest['modules'] as $moduleCode => $moduleMeta) {
            $moduleAvailable[$moduleCode] = $apiEnabled && ApiHelper::isModuleEnabled($conf, (string) $moduleCode);
        }

        return Response::html(View::capture('pages/doc', [
            'title' => 'API 接口文档 - ' . (string) ($conf['title'] ?? ''),
            'siteTitle' => (string) ($conf['title'] ?? ''),
            'manifest' => $manifest,
            'baseUrl' => $baseUrl,
            'apiEnabled' => $apiEnabled,
            'moduleActions' => $moduleActions,
            'moduleAvailable' => $moduleAvailable,
        ]));
    }
}
