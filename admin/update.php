<?php
use RainbowDrive\Update\DatabaseMigrator;
use RainbowDrive\Update\GitHubUpdateClient;
use RainbowDrive\Update\MarkdownRenderer;
use RainbowDrive\Update\PackageExtractor;
use RainbowDrive\Update\UpdateConfig;

define('IN_ADMIN', true);
require("../includes/common.php");

if(!$islogin) exit("<script language='javascript'>window.location.href='./login.php';</script>");
$title = '系统更新';
include './head.php';

$csrf = csrf_token();
$act = isset($_REQUEST['act']) ? (string) $_REQUEST['act'] : 'check';
$forceRefresh = isset($_GET['refresh']) && (string) $_GET['refresh'] === '1';

$tempDir = SYSTEM_ROOT . 'cache/';
if (!is_dir($tempDir)) {
    @mkdir($tempDir, 0775, true);
}

$client = new GitHubUpdateClient($tempDir);
$migrator = new DatabaseMigrator($DB, ROOT . 'database/migrations');

function render_update_msg(string $type, string $text): void
{
    $icons = [
        'success' => 'check-circle',
        'error' => 'times-circle',
        'warning' => 'exclamation-triangle',
        'info' => 'info-circle',
    ];
    $icon = $icons[$type] ?? 'info-circle';
    echo '<div class="update-message ' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . '"><i class="fa fa-' . $icon . '"></i> ' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</div>';
    @flush();
}

function validate_update_csrf(string $expected): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        return false;
    }
    return isset($_POST['csrf_token']) && hash_equals($expected, (string) $_POST['csrf_token']);
}

if (!class_exists('ZipArchive')) {
    echo '<div class="container"><div class="card"><div class="card-body">';
    echo '<div class="alert alert-danger"><i class="fa fa-exclamation-circle"></i> 您的服务器未启用 ZipArchive 扩展，无法使用在线更新功能。</div>';
    echo '</div></div></div></body></html>';
    exit;
}

if ($act === 'do_migrate') {
    @ob_end_flush();
    @ob_implicit_flush(true);
    ?>
    <div class="container">
        <div class="page-header-section">
            <div class="page-title">
                <div class="page-title-icon"><i class="fa fa-database"></i></div>
                <h1>数据库更新</h1>
            </div>
        </div>
        <div class="card update-progress-card">
            <div class="card-header">
                <h3><i class="fa fa-cogs"></i> 数据库更新进度</h3>
            </div>
            <div class="card-body">
                <div class="update-log">
    <?php
    if (!validate_update_csrf($csrf)) {
        render_update_msg('error', '请求已失效，请返回重试。');
    } else {
        $pending = $migrator->getPendingMigrations();
        if (empty($pending)) {
            render_update_msg('success', '数据库已是最新状态，无需更新。');
        } else {
            render_update_msg('info', '检测到 ' . count($pending) . ' 项待执行的数据库更新，正在依次执行…');
            $result = $migrator->runPending(static function (string $stage, string $version, ?string $error): void {
                if ($stage === 'running') {
                    render_update_msg('info', '正在执行数据库更新：' . $version);
                } elseif ($stage === 'done') {
                    render_update_msg('success', '已完成数据库更新：' . $version);
                } elseif ($stage === 'error') {
                    render_update_msg('error', '数据库更新失败（' . $version . '）：' . ($error ?? '未知错误'));
                }
            });
            if ($result['ok']) {
                render_update_msg('success', '全部数据库更新执行完成。');
            } else {
                render_update_msg('warning', '数据库更新已中断，请排查错误后重新执行。');
            }
        }
    }
    echo '</div><div class="update-actions"><a class="btn btn-primary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回系统更新</a> <a class="btn btn-secondary" href="./"><i class="fa fa-home"></i> 返回首页</a></div></div></div></div></body></html>';
    exit;
}

if ($act === 'do_update') {
    @set_time_limit(0);
    @ob_end_flush();
    @ob_implicit_flush(true);
    ?>
    <div class="container">
        <div class="page-header-section">
            <div class="page-title">
                <div class="page-title-icon"><i class="fa fa-refresh"></i></div>
                <h1>系统更新</h1>
            </div>
        </div>

        <div class="card update-progress-card">
            <div class="card-header">
                <h3><i class="fa fa-download"></i> 更新进度</h3>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    <i class="fa fa-exclamation-triangle"></i>
                    <strong>注意：</strong>更新过程中请勿关闭页面，建议更新前先备份网站文件和数据库。
                </div>
                <div class="update-log">
    <?php
    if (!validate_update_csrf($csrf)) {
        render_update_msg('error', '请求已失效，请返回系统更新页面重试。');
        echo '</div><div class="update-actions"><a class="btn btn-secondary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回</a></div></div></div></div></body></html>';
        exit;
    }

    render_update_msg('info', '正在获取并验证签名更新清单…');
    $manifestResult = $client->fetchVerifiedManifest(true);
    if (!$manifestResult['ok'] || !is_array($manifestResult['data'])) {
        render_update_msg('error', '获取更新清单失败：' . GitHubUpdateClient::errorLabel((string) ($manifestResult['error'] ?? 'unknown')));
        echo '</div><div class="update-actions"><a class="btn btn-secondary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回</a></div></div></div></div></body></html>';
        exit;
    }

    $manifest = $manifestResult['data'];
    $remoteCode = (int) ($manifest['version_code'] ?? 0);
    $remoteName = (string) ($manifest['version_name'] ?? '');
    $minPhp = trim((string) ($manifest['min_php'] ?? ''));

    if ($remoteCode <= VERSION_CODE) {
        render_update_msg('success', '当前已是最新版本（v' . APP_VERSION . '），无需更新。');
        echo '</div><div class="update-actions"><a class="btn btn-primary" href="./"><i class="fa fa-home"></i> 返回首页</a></div></div></div></div></body></html>';
        exit;
    }

    if ($minPhp !== '' && version_compare(PHP_VERSION, $minPhp, '<')) {
        render_update_msg('error', '新版本需要 PHP ' . $minPhp . ' 及以上，当前 PHP 版本为 ' . PHP_VERSION . '。');
        echo '</div><div class="update-actions"><a class="btn btn-secondary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回</a></div></div></div></div></body></html>';
        exit;
    }

    render_update_msg('success', '数字签名校验通过，准备从 v' . APP_VERSION . '（#' . VERSION_CODE . '）升级到 v' . $remoteName . '（#' . $remoteCode . '）。');

    $localZip = $tempDir . 'update_' . $remoteCode . '.zip';
    $downloadResult = $client->downloadVerifiedPackage(
        $manifest,
        $localZip,
        static function (int $attempt, int $total, bool $viaMirror): void {
            if ($attempt === 1) {
                render_update_msg('info', '正在下载更新包并校验完整性…');
            } elseif (!$viaMirror) {
                render_update_msg('info', '正在切换官方直连线路下载更新包…');
            } else {
                render_update_msg('info', '当前下载节点不可用，正在自动切换备用线路（' . $attempt . '/' . $total . '）…');
            }
        }
    );

    if (!$downloadResult['ok']) {
        @unlink($localZip);
        render_update_msg('error', '下载或校验更新包失败：' . GitHubUpdateClient::errorLabel((string) ($downloadResult['error'] ?? 'download_failed')));
        echo '</div><div class="update-actions"><a class="btn btn-secondary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回</a></div></div></div></div></body></html>';
        exit;
    }
    render_update_msg('success', '更新包下载完成，SHA256 完整性校验通过。');

    render_update_msg('info', '正在解压覆盖程序文件（自动保护配置文件与上传数据）…');
    $extractor = new PackageExtractor();
    $extractError = null;
    $extractResult = $extractor->extract($localZip, ROOT, $extractError);
    @unlink($localZip);

    if ($extractResult === false) {
        render_update_msg('error', '解压更新包失败：' . (string) ($extractError ?? 'extract_failed'));
        echo '</div><div class="update-actions"><a class="btn btn-secondary" href="./update.php"><i class="fa fa-arrow-left"></i> 返回</a></div></div></div></div></body></html>';
        exit;
    }

    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }

    render_update_msg('success', '程序文件更新完成（已写入 ' . (int) $extractResult['extracted'] . ' 个文件，跳过 ' . (int) $extractResult['skipped'] . ' 个受保护路径）。');

    $freshMigrator = new DatabaseMigrator($DB, ROOT . 'database/migrations');
    $pendingMigrations = $freshMigrator->getPendingMigrations();
    $migrationOk = true;
    if (!empty($pendingMigrations)) {
        render_update_msg('info', '检测到 ' . count($pendingMigrations) . ' 项数据库更新，正在执行…');
        $migrationResult = $freshMigrator->runPending(static function (string $stage, string $version, ?string $error): void {
            if ($stage === 'running') {
                render_update_msg('info', '正在执行数据库更新：' . $version);
            } elseif ($stage === 'done') {
                render_update_msg('success', '已完成数据库更新：' . $version);
            } elseif ($stage === 'error') {
                render_update_msg('error', '数据库更新失败（' . $version . '）：' . ($error ?? '未知错误'));
            }
        });
        $migrationOk = (bool) $migrationResult['ok'];
    } else {
        render_update_msg('info', '本次更新无需变更数据库结构。');
    }

    if ($migrationOk) {
        render_update_msg('success', '系统更新完成！当前版本：v' . $remoteName . '（#' . $remoteCode . '）');
    } else {
        render_update_msg('warning', '程序文件已更新，但部分数据库更新未完成，请在系统更新页面重新执行数据库更新。');
    }

    echo '</div><div class="update-actions"><a class="btn btn-primary" href="./"><i class="fa fa-home"></i> 返回首页</a> <a class="btn btn-secondary" href="./update.php?refresh=1"><i class="fa fa-refresh"></i> 重新检查</a></div>';
    echo '</div></div></div></div></body></html>';
    exit;
}

$manifestResult = $client->fetchVerifiedManifest($forceRefresh);
$info = $manifestResult['ok'] && is_array($manifestResult['data']) ? $manifestResult['data'] : null;
$errorText = !$manifestResult['ok'] ? GitHubUpdateClient::errorLabel((string) ($manifestResult['error'] ?? 'manifest_fetch_failed')) : null;
$remoteCode = $info ? (int) ($info['version_code'] ?? 0) : 0;
$remoteName = $info ? (string) ($info['version_name'] ?? '') : '';
$hasUpdate = $info !== null && $remoteCode > VERSION_CODE;
$changelog = $info ? trim((string) ($info['changelog'] ?? '')) : '';
$releaseUrl = $info ? trim((string) ($info['release_url'] ?? '')) : '';
$pendingMigrations = [];
$migrationCheckError = null;
try {
    $pendingMigrations = $migrator->getPendingMigrations();
} catch (\Throwable $e) {
    $migrationCheckError = $e->getMessage();
}
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-refresh"></i></div>
            <h1>系统更新</h1>
        </div>
    </div>

    <?php if (!empty($pendingMigrations)): ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-database"></i> 待执行的数据库更新</h3>
        </div>
        <div class="card-body">
            <div class="update-status warning">
                <div class="status-icon">
                    <i class="fa fa-database"></i>
                </div>
                <div class="status-content">
                    <h3>检测到 <?php echo count($pendingMigrations); ?> 项待执行的数据库更新</h3>
                    <p>当前源码包含尚未同步到数据库的表结构或初始数据变更，请立即执行以保证功能正常。</p>
                    <div class="status-actions">
                        <form method="post" action="?act=do_migrate" style="display:inline;" onsubmit="return confirm('确定立即执行数据库更新吗？建议先备份数据库。')">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn btn-warning">
                                <i class="fa fa-play"></i> 立即执行数据库更新
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php elseif ($migrationCheckError !== null): ?>
    <div class="alert alert-warning">
        <i class="fa fa-exclamation-triangle"></i> 检查数据库更新状态失败：<?php echo htmlspecialchars($migrationCheckError, ENT_QUOTES, 'UTF-8'); ?>
    </div>
    <?php endif; ?>

    <?php if ($errorText !== null): ?>
    <div class="card">
        <div class="card-body">
            <div class="update-status error">
                <div class="status-icon">
                    <i class="fa fa-times-circle"></i>
                </div>
                <div class="status-content">
                    <h3>检查更新失败</h3>
                    <p><?php echo htmlspecialchars($errorText, ENT_QUOTES, 'UTF-8'); ?></p>
                    <div class="status-actions">
                        <a href="./update.php?refresh=1" class="btn btn-primary"><i class="fa fa-refresh"></i> 重新检查</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-info-circle"></i> 更新状态</h3>
        </div>
        <div class="card-body">
            <?php if ($hasUpdate): ?>
            <div class="update-status has-update">
                <div class="status-icon">
                    <i class="fa fa-download"></i>
                </div>
                <div class="status-content">
                    <h3>发现新版本 v<?php echo htmlspecialchars($remoteName, ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p>当前版本：<strong>v<?php echo htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8'); ?></strong>（#<?php echo (int) VERSION_CODE; ?>） &rarr; 最新版本：<strong>v<?php echo htmlspecialchars($remoteName, ENT_QUOTES, 'UTF-8'); ?></strong>（#<?php echo (int) $remoteCode; ?>）</p>
                    <div class="status-actions">
                        <form method="post" action="?act=do_update" style="display:inline;" onsubmit="return confirm('确定要执行在线更新吗？更新将自动覆盖程序文件并执行数据库更新，建议先做好备份。')">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fa fa-download"></i> 立即更新
                            </button>
                        </form>
                        <a href="./update.php?refresh=1" class="btn btn-secondary">
                            <i class="fa fa-refresh"></i> 重新检查
                        </a>
                        <?php if ($releaseUrl !== '' && preg_match('/^https:\/\//i', $releaseUrl)): ?>
                        <a href="<?php echo htmlspecialchars($releaseUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                            <i class="fa fa-github"></i> 查看发布页
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="update-status latest">
                <div class="status-icon">
                    <i class="fa fa-check-circle"></i>
                </div>
                <div class="status-content">
                    <h3>当前已是最新版本</h3>
                    <p>当前版本：<strong>v<?php echo htmlspecialchars(APP_VERSION, ENT_QUOTES, 'UTF-8'); ?></strong>（#<?php echo (int) VERSION_CODE; ?>），已通过官方签名校验。</p>
                    <div class="status-actions">
                        <a href="./update.php?refresh=1" class="btn btn-primary">
                            <i class="fa fa-refresh"></i> 重新检查
                        </a>
                        <a href="https://github.com/<?php echo htmlspecialchars(UpdateConfig::repo(), ENT_QUOTES, 'UTF-8'); ?>/releases" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                            <i class="fa fa-github"></i> GitHub 发布记录
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($changelog !== ''): ?>
    <div class="card">
        <div class="card-header">
            <h3><i class="fa fa-file-text-o"></i> 更新说明（v<?php echo htmlspecialchars($remoteName, ENT_QUOTES, 'UTF-8'); ?>）</h3>
        </div>
        <div class="card-body">
            <div class="changelog-content"><?php echo MarkdownRenderer::render($changelog); ?></div>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<style>
.update-status {
    display: flex;
    align-items: center;
    gap: 24px;
    padding: 28px;
}

.status-icon {
    width: 72px;
    height: 72px;
    border-radius: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 32px;
    flex-shrink: 0;
}

.update-status.latest .status-icon {
    background: #e7f8ef;
    color: #0f7a4d;
}

.update-status.has-update .status-icon {
    background: #e6f6f4;
    color: #0d9488;
}

.update-status.error .status-icon {
    background: #fdecec;
    color: #dc2626;
}

.update-status.warning .status-icon {
    background: #fff4e0;
    color: #a96406;
}

.status-content h3 {
    margin: 0 0 8px 0;
    font-size: 18px;
    font-weight: 600;
    color: var(--text-primary);
}

.status-content p {
    margin: 0 0 16px 0;
    color: var(--text-secondary);
}

.status-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}

.changelog-content {
    font-size: 14px;
    line-height: 1.8;
    color: var(--text-primary);
    word-break: break-word;
    text-align: left;
    padding: 18px 20px;
    background: #f8fafc;
    border-radius: 10px;
    border: 1px solid #edf1f6;
}

.changelog-content h1,
.changelog-content h2,
.changelog-content h3,
.changelog-content h4 {
    margin: 14px 0 8px;
    font-weight: 600;
    color: #0f172a;
    line-height: 1.4;
}

.changelog-content h1:first-child,
.changelog-content h2:first-child,
.changelog-content h3:first-child,
.changelog-content h4:first-child {
    margin-top: 0;
}

.changelog-content h1 { font-size: 18px; }
.changelog-content h2 { font-size: 16px; }
.changelog-content h3 { font-size: 15px; }
.changelog-content h4 { font-size: 14px; }

.changelog-content p {
    margin: 0 0 10px;
}

.changelog-content p:last-child,
.changelog-content ul:last-child,
.changelog-content ol:last-child,
.changelog-content pre:last-child,
.changelog-content blockquote:last-child {
    margin-bottom: 0;
}

.changelog-content ul,
.changelog-content ol {
    margin: 0 0 10px;
    padding-left: 20px;
}

.changelog-content li {
    margin: 4px 0;
}

.changelog-content code {
    padding: 2px 6px;
    border-radius: 5px;
    background: #e2e8f0;
    color: #0f172a;
    font-size: 12.5px;
    font-family: Consolas, Monaco, monospace;
}

.changelog-content pre {
    margin: 10px 0;
    padding: 12px 14px;
    border-radius: 8px;
    background: #0f172a;
    color: #e2e8f0;
    overflow-x: auto;
}

.changelog-content pre code {
    padding: 0;
    background: transparent;
    color: inherit;
}

.changelog-content blockquote {
    margin: 10px 0;
    padding: 8px 14px;
    border-left: 3px solid var(--primary-color);
    background: #ffffff;
    color: #475569;
    border-radius: 0 8px 8px 0;
}

.changelog-content hr {
    border: 0;
    border-top: 1px solid #e2e8f0;
    margin: 14px 0;
}

.changelog-content a {
    color: var(--primary-color);
    text-decoration: underline;
}

.update-progress-card {
    max-width: 820px;
    margin: 0 auto;
}

.update-log {
    background: #f8fafc;
    border: 1px solid #edf1f6;
    border-radius: 10px;
    padding: 16px 20px;
    margin: 18px 0;
    max-height: 440px;
    overflow-y: auto;
}

.update-message {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 0;
    border-bottom: 1px solid #edf1f6;
    font-size: 13.5px;
}

.update-message:last-child {
    border-bottom: none;
}

.update-message i {
    font-size: 15px;
    width: 18px;
    text-align: center;
    flex-shrink: 0;
}

.update-message.success {
    color: #0f7a4d;
}

.update-message.error {
    color: #dc2626;
}

.update-message.warning {
    color: #a96406;
}

.update-message.info {
    color: #0f766e;
}

.update-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    padding-top: 16px;
    border-top: 1px solid #edf1f6;
}

@media (max-width: 767px) {
    .update-status {
        flex-direction: column;
        text-align: center;
        padding: 20px;
    }

    .status-actions {
        justify-content: center;
    }
}
</style>

</body>
</html>
