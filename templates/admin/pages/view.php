<?php

declare(strict_types=1);

use KnotholeDisk\Support\Asset;
use KnotholeDisk\Support\View;

return static function (array $data): void {
    $row = is_array($data['row'] ?? null) ? $data['row'] : [];
    $uploader = is_array($data['uploader'] ?? null) ? $data['uploader'] : null;
    $title = (string) ($data['title'] ?? '文件详情');
    $assetPrefix = (string) ($data['assetPrefix'] ?? '../assets/');
    $isViewable = !empty($data['isViewable']);
    $viewType = (string) ($data['viewType'] ?? '');
    $mime = (string) ($data['mime'] ?? 'application/octet-stream');
    $hash = (string) ($row['hash'] ?? '');
    $name = (string) ($row['name'] ?? '');
    $ownerUid = intval($row['uid'] ?? 0);
?>
<!DOCTYPE html>
<html lang="zh-cn">
<head>
    <meta charset="utf-8"/>
    <meta name="renderer" content="webkit">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= View::e($title) ?></title>
    <link href="<?= View::e(Asset::cdn('font_awesome_css')) ?>" rel="stylesheet"/>
    <link href="<?= View::e(Asset::url('css/admin/view.css', $assetPrefix)) ?>" rel="stylesheet"/>
</head>
<body>
    <div class="file-view-container">
        <div class="file-view-header">
            <div class="header-left">
                <i class="fa <?= View::e($data['icon'] ?? 'fa-file-o') ?> file-icon"></i>
                <div class="file-title">
                    <h1><?= View::e($name) ?></h1>
                    <span class="file-hash">Hash: <?= View::e($hash) ?></span>
                </div>
            </div>
            <div class="header-right">
                <?php if ($isViewable): ?>
                <button type="button" class="btn btn-primary" id="previewBtn">
                    <i class="fa fa-eye"></i> 在线预览
                </button>
                <?php endif; ?>
                <a href="down.php?hash=<?= View::e($hash) ?>" class="btn btn-success">
                    <i class="fa fa-download"></i> 下载文件
                </a>
                <button type="button" class="btn btn-secondary" id="closeFileView">
                    <i class="fa fa-times"></i> 关闭
                </button>
            </div>
        </div>

        <div class="file-view-content">
            <div class="file-info-panel">
                <div class="info-section">
                    <h3><i class="fa fa-info-circle"></i> 基本信息</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">文件名称</span>
                            <span class="info-value" title="<?= View::e($name) ?>"><?= View::e($name) ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">文件格式</span>
                            <span class="info-value">
                                <span class="file-type-badge"><?= View::e($data['typeDisplay'] ?? '未知') ?></span>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">文件大小</span>
                            <span class="info-value"><?= View::e($data['sizeText'] ?? '') ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">文件状态</span>
                            <span class="info-value">
                                <?php if (intval($row['block'] ?? 0) === 0): ?>
                                <span class="status-badge normal"><i class="fa fa-check-circle"></i> 正常</span>
                                <?php else: ?>
                                <span class="status-badge banned"><i class="fa fa-ban"></i> 已屏蔽</span>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="info-section">
                    <h3><i class="fa fa-clock-o"></i> 时间信息</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">上传时间</span>
                            <span class="info-value"><?= View::e($row['addtime'] ?? '') ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">最后访问</span>
                            <span class="info-value"><?= View::e(!empty($row['lasttime']) ? (string) $row['lasttime'] : '暂无记录') ?></span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">下载次数</span>
                            <span class="info-value"><i class="fa fa-download"></i> <?= intval($row['count'] ?? 0) ?> 次</span>
                        </div>
                    </div>
                </div>

                <div class="info-section">
                    <h3><i class="fa fa-user"></i> 上传者信息</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">上传者</span>
                            <span class="info-value">
                                <?php if ($ownerUid > 0 && $uploader !== null): ?>
                                <i class="fa fa-user-circle"></i> <?= View::e($uploader['username'] ?? '') ?>
                                <span class="uid-badge">UID: <?= $ownerUid ?></span>
                                <?php else: ?>
                                <i class="fa fa-user-o"></i> 游客上传
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="info-item">
                            <span class="info-label">上传IP</span>
                            <span class="info-value">
                                <i class="fa fa-globe"></i> <?= View::e($row['ip'] ?? '') ?>
                            </span>
                        </div>
                        <?php if ($ownerUid > 0 && $uploader !== null && (string) ($uploader['email'] ?? '') !== ''): ?>
                        <div class="info-item">
                            <span class="info-label">联系邮箱</span>
                            <span class="info-value"><?= View::e($uploader['email'] ?? '') ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($row['pwd'])): ?>
                <div class="info-section">
                    <h3><i class="fa fa-lock"></i> 访问控制</h3>
                    <div class="info-grid">
                        <div class="info-item">
                            <span class="info-label">下载密码</span>
                            <span class="info-value">
                                <span class="pwd-badge"><i class="fa fa-key"></i> 已启用加密保护</span>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <div class="info-section">
                    <h3><i class="fa fa-link"></i> 文件链接</h3>
                    <?php if ((string) ($data['directLink'] ?? '') === '' && (string) ($data['pageLink'] ?? '') === ''): ?>
                    <p class="link-empty">该文件尚未开启直链或普通分享链接。</p>
                    <?php else: ?>
                    <div class="link-list">
                        <?php if ((string) ($data['directLink'] ?? '') !== ''): ?>
                        <div class="link-item">
                            <span class="link-label">文件直链</span>
                            <div class="link-input-group">
                                <input type="text" value="<?= View::e($data['directLink'] ?? '') ?>" readonly id="directLink">
                                <button type="button" class="btn-copy btn-copy-link" data-target="directLink">
                                    <i class="fa fa-copy"></i>
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ((string) ($data['pageLink'] ?? '') !== ''): ?>
                        <div class="link-item">
                            <span class="link-label">分享链接</span>
                            <div class="link-input-group">
                                <input type="text" value="<?= View::e($data['pageLink'] ?? '') ?>" readonly id="pageLink">
                                <button type="button" class="btn-copy btn-copy-link" data-target="pageLink">
                                    <i class="fa fa-copy"></i>
                                </button>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($isViewable): ?>
            <div class="file-preview-panel" id="previewPanel" hidden>
                <div class="preview-header">
                    <h3><i class="fa fa-eye"></i> 在线预览</h3>
                    <button type="button" class="btn-close-preview">
                        <i class="fa fa-times"></i>
                    </button>
                </div>
                <div class="preview-content">
                    <?php if ($viewType === 'image'): ?>
                    <img src="down.php?hash=<?= View::e($hash) ?>" alt="<?= View::e($name) ?>" class="preview-image">
                    <?php elseif ($viewType === 'video'): ?>
                    <video controls class="preview-video">
                        <source src="down.php?hash=<?= View::e($hash) ?>" type="<?= View::e($mime) ?>">
                        您的浏览器不支持视频播放
                    </video>
                    <?php elseif ($viewType === 'audio'): ?>
                    <audio controls class="preview-audio">
                        <source src="down.php?hash=<?= View::e($hash) ?>" type="<?= View::e($mime) ?>">
                        您的浏览器不支持音频播放
                    </audio>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="toast" id="toast">
        <i class="fa fa-check-circle"></i>
        <span id="toastMsg">复制成功</span>
    </div>

    <script src="<?= View::e(Asset::url('js/admin/view.js', $assetPrefix)) ?>"></script>
</body>
</html>
<?php
};
