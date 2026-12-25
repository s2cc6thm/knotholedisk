<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\TrafficResetDiagnosticService;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;

final class TrafficResetDiagnosticController extends Controller
{
    public function handle(): Response
    {
        $isCli = PHP_SAPI === 'cli';
        if (!$isCli && !$this->ctx->isAdmin()) {
            return Response::text('请先登录管理员账号！', 403);
        }
        $service = $this->ctx->services()->admin()->trafficResetDiagnostic();
        $output = $this->renderReport($service->report());
        if ($isCli) {
            fwrite(STDOUT, $output);
            $this->runCli($service);
            fwrite(STDOUT, "\n=== 诊断完成 ===\n");
            return Response::empty(200);
        }
        return Response::text($output . "\n=== 诊断完成 ===\n");
    }

    /**
     * @param array<string, mixed> $report
     */
    private function renderReport(array $report): string
    {
        $output = "=== 树洞网盘流量配额重置诊断工具 ===\n\n";
        $output .= "1. 系统配置:\n";
        foreach ($report['config'] as $key => $value) {
            $output .= "   {$key}: {$value}\n";
        }
        $output .= "\n2. 数据库字段检查:\n";
        foreach ($report['fields'] as $field => $exists) {
            $output .= "   {$field}: " . ($exists ? '存在' : '缺失') . "\n";
        }
        $output .= "\n3. 用户重置状态（前 10 位）:\n";
        foreach ($report['users'] as $user) {
            $output .= "   UID {$user['uid']} ({$user['username']}): 已用 " . round($user['traffic_used'] / 1048576, 2)
                . ' MB, 额外 ' . round($user['u_traffic_quota'] / 1048576, 2)
                . ' MB, 上次重置 ' . $user['last_traffic_reset_time'] . "\n";
            if ($user['next_reset_text'] !== '') {
                $output .= '     下次重置: ' . $user['next_reset_text'] . "\n";
            }
        }
        $output .= "\n4. 流量日志统计:\n";
        $output .= '   总日志条数: ' . $report['log_count'] . "\n";
        if ($report['log_count'] > 0) {
            $output .= '   最近记录时间: ' . $report['recent_time'] . "\n";
        }
        return $output;
    }

    private function runCli(TrafficResetDiagnosticService $service): void
    {
        fwrite(STDOUT, "\n5. CLI 修复选项:\n");
        fwrite(STDOUT, "   [1] 修复缺失的数据库字段\n");
        fwrite(STDOUT, "   [2] 为缺失基准时间的用户补充重置时间\n");
        fwrite(STDOUT, "   [3] 检查指定用户状态\n");
        fwrite(STDOUT, "   [4] 执行一次到期用户重置检查\n");
        fwrite(STDOUT, "   [0] 退出\n\n");
        fwrite(STDOUT, '请选择操作 (0-4): ');
        $handle = fopen('php://stdin', 'r');
        $choice = $handle !== false ? trim((string) fgets($handle)) : '0';
        if ($handle !== false) {
            fclose($handle);
        }
        switch ($choice) {
            case '1':
                $result = $service->repairMissingFields();
                $applied = is_array($result['executed'] ?? null) ? $result['executed'] : [];
                if (!empty($result['ok'])) {
                    fwrite(STDOUT, '   已执行迁移: ' . ($applied === [] ? '无待执行迁移' : implode(', ', $applied)) . "\n");
                } else {
                    fwrite(STDOUT, '   执行失败: ' . (string) ($result['error'] ?? '未知错误') . "\n");
                }
                break;
            case '2':
                fwrite(STDOUT, '   已补充 ' . $service->fillBaseline() . " 个用户的基准时间\n");
                break;
            case '3':
                fwrite(STDOUT, '请输入用户ID: ');
                $handle = fopen('php://stdin', 'r');
                $targetUid = $handle !== false ? intval(trim((string) fgets($handle))) : 0;
                if ($handle !== false) {
                    fclose($handle);
                }
                if ($targetUid > 0) {
                    $status = $service->userStatus($targetUid);
                    if ($status) {
                        fwrite(STDOUT, "   重置周期: {$status['reset_interval_days']} 天\n");
                        fwrite(STDOUT, '   上次重置: ' . ($status['last_reset_time'] ?? '无') . "\n");
                        fwrite(STDOUT, '   已用流量: ' . round(intval($status['traffic_used']) / 1048576, 2) . " MB\n");
                        fwrite(STDOUT, '   下次重置: ' . ($status['next_reset_time'] ?? '无') . "\n");
                    } else {
                        fwrite(STDOUT, "   用户不存在\n");
                    }
                }
                break;
            case '4':
                fwrite(STDOUT, '   已重置 ' . $service->resetExpired() . " 个到期用户\n");
                break;
            default:
                fwrite(STDOUT, "已退出\n");
                break;
        }
    }
}
