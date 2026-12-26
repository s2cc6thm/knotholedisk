<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Update\GitHubUpdateClient;

final class OverviewActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch('');
    }

    public function dispatch(string $action): Response
    {
        return match ($action) {
            'get_count' => Response::json(array_merge(
                ['code' => 0],
                ($this->ctx->services()->admin()->dashboardAdmin())->counts()
            )),
            'get_popup_notice' => $this->popupNotice(),
            'get_update_notice' => $this->updateNotice(),
            'ip_type' => $this->ipTypes(),
            default => Response::jsonError('No Act', -4),
        };
    }

    private function popupNotice(): Response
    {
        $client = new GitHubUpdateClient(rtrim(ROOT, '/\\') . '/storage/cache');
        $bundle = $client->fetchNoticeBundle($this->ctx->request->queryString('refresh') === '1');
        if (!$bundle['ok'] || !is_array($bundle['data'] ?? null)) {
            return Response::jsonError('弹窗公告请求失败');
        }
        $dismissedIds = [];
        foreach ($this->ctx->request->cookies as $cookieName => $cookieVal) {
            if (str_starts_with((string) $cookieName, 'popup_notice_') && (string) $cookieVal === '1') {
                $dismissedIds[] = substr((string) $cookieName, strlen('popup_notice_'));
            }
        }
        $popup = $client->resolvePopupForVersion($bundle['data'], VERSION_CODE, $dismissedIds);
        if ($popup === null) {
            return Response::jsonError('暂无弹窗公告', 1);
        }
        return Response::json(['code' => 0, 'data' => $popup]);
    }

    private function updateNotice(): Response
    {
        $client = new GitHubUpdateClient(rtrim(ROOT, '/\\') . '/storage/cache');
        $bundle = $client->fetchNoticeBundle($this->ctx->request->queryString('refresh') === '1');
        if (!$bundle['ok'] || !is_array($bundle['data'] ?? null)) {
            return Response::jsonError('公告拉取失败，请稍后重试');
        }
        return Response::json([
            'code' => 0,
            'data' => $bundle['data']['notices'] ?? [],
            'updated_at' => $bundle['data']['updated_at'] ?? '',
            'stale' => !empty($bundle['stale']),
        ]);
    }

    private function ipTypes(): Response
    {
        $rows = [];
        foreach ([0 => '0_X_FORWARDED_FOR', 1 => '1_X_REAL_IP', 2 => '2_REMOTE_ADDR'] as $type => $name) {
            $ip = Http::realIp($type);
            $rows[] = ['name' => $name, 'ip' => $ip, 'city' => Http::getIpCity($ip)];
        }
        return Response::json($rows);
    }
}
