<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $showPasswordGate = !empty($data['showPasswordGate']);
    $hash = (string) ($data['hash'] ?? '');
    $pwdError = !empty($data['pwdError']);
    $pwdLocked = !empty($data['pwdLocked']);
    if ($showPasswordGate) {
?>
<div class="pwd-overlay">
    <div class="pwd-modal">
        <div class="icon"><i class="fa fa-lock"></i></div>
        <h3>请输入访问密码</h3>
        <form method="post" action="file.php?hash=<?= View::e(rawurlencode($hash)) ?>">
            <input type="hidden" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
            <input type="password" name="pwd" id="pwd-input" placeholder="请输入密码" autofocus required>
            <button type="submit" id="pwd-submit" class="cb-btn cb-btn-alt-primary">确认访问</button>
        </form>
        <div class="error-msg<?= ($pwdError || $pwdLocked) ? ' is-visible' : '' ?>" id="pwd-error"><?= $pwdLocked ? '尝试次数过多，请稍后再试' : ($pwdError ? '密码错误，请重试' : '') ?></div>
    </div>
</div>
<?php
        return;
    }

    $row = is_array($data['row'] ?? null) ? $data['row'] : [];
    $viewer = is_array($data['viewer'] ?? null) ? $data['viewer'] : [];
    $name = (string) ($row['name'] ?? '');
    $fileType = (int) ($viewer['fileType'] ?? 0);
    $viewType = (string) ($viewer['viewType'] ?? '');
    $block = (int) ($row['block'] ?? 0);
    $isMine = !empty($data['isMine']);
    $isOwner = !empty($data['isOwner']);
    $isQuotaExceeded = !empty($data['isQuotaExceeded']);
    $isQuotaExceededPublic = !empty($data['isQuotaExceededPublic']);
    $quotaMessage = (string) ($data['quotaMessage'] ?? '');
    $directShareEnabled = !empty($data['directShareEnabled']);
    $normalShareEnabled = !empty($data['normalShareEnabled']);
    $isPaid = !empty($data['isPaid']);
    $officeUrl = (string) ($data['officeUrl'] ?? '');
    $htmlCode = (string) ($data['htmlCode'] ?? '');
    $htmlCode2 = (string) ($data['htmlCode2'] ?? '');
    $ubbCode = (string) ($data['ubbCode'] ?? '');
    $playerConfig = is_array($data['playerConfig'] ?? null) ? $data['playerConfig'] : null;
    $textPreview = is_array($data['textPreview'] ?? null) ? $data['textPreview'] : null;
    $isLoggedIn = !empty($data['isLoggedIn']);
    $ggFile = (string) ($data['ggFile'] ?? '');
    $detailConfig = [
        'managerReturnUrl' => (string) ($data['managerReturnUrl'] ?? 'guest.php'),
        'payPrice' => (string) ($data['payPrice'] ?? '0.00'),
        'qrText' => (string) ($data['thisUrl'] ?? ''),
        'isLoggedIn' => $isLoggedIn,
        'loginUrl' => '../user/login.php',
        'textPreview' => $textPreview,
    ];
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-3"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa <?= View::e($viewer['icon'] ?? 'fa-file-o') ?>"></i> <?= View::e($viewer['title'] ?? '文件查看') ?></span>
            <h1 class="fv-hero-name"><?= View::e($name) ?></h1>
            <div class="fv-hero-meta">
                <span class="fv-meta-tag is-size"><i class="fa fa-hdd-o"></i><?= View::e($row['size_text'] ?? '') ?></span>
                <span class="fv-meta-tag is-type"><i class="fa fa-file-o"></i><?= View::e(strtoupper((string) ($row['type'] ?: 'file'))) ?></span>
                <span class="fv-meta-tag is-time"><i class="fa fa-clock-o"></i>上传于 <?= View::e($row['addtime'] ?? '') ?></span>
            </div>
        </div>
        <div class="cb-page-hero-actions">
            <a href="./" class="cb-btn cb-btn-alt-secondary">
                <i class="fa fa-home cb-icon-muted"></i>
                <span>返回首页</span>
            </a>
            <?php if (!$isQuotaExceeded && !($fileType === 3 && $block !== 0)): ?>
            <a href="<?= View::e($data['downloadUrl'] ?? '') ?>" class="cb-btn cb-btn-alt-primary">
                <i class="fa fa-download cb-icon-muted"></i>
                <span>下载文件</span>
            </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="cb-content">
    <div class="fv-layout">
        <div class="fv-main">
            <section class="cb-block">
                <div class="cb-block-body">
                    <?php if ($isOwner && $isQuotaExceededPublic): ?>
                    <div class="quota-warning"><i class="fa fa-exclamation-triangle"></i><span>提示：您的配额已超出限制（<?= View::e($quotaMessage) ?>），其他用户暂时无法通过外链下载或预览此文件。</span></div>
                    <?php endif; ?>
                    <?php if ($isQuotaExceeded): ?>
                    <div class="quota-error">
                        <i class="fa fa-exclamation-triangle"></i>
                        <h4><?= View::e($name) ?></h4>
                        <p><?= View::e($row['size_text'] ?? '') ?></p>
                        <p><?= View::e($quotaMessage) ?>，文件暂时无法预览或下载。</p>
                    </div>
                    <?php elseif ($fileType === 1): ?>
                    <div class="file-preview-area">
                        <a href="<?= View::e($data['viewUrl'] ?? '') ?>" title="点击查看原图"><img alt="<?= View::e($name) ?>" src="<?= View::e($data['viewUrl'] ?? '') ?>"></a>
                    </div>
                    <?php elseif ($fileType === 2): ?>
                    <div id="aplayer"></div>
                    <?php elseif ($fileType === 3 && $block === 0): ?>
                    <div class="videoplayer fv-video-wrap"></div>
                    <?php elseif ($fileType === 3): ?>
                    <div class="file-preview-area">
                        <div class="file-preview-icon"><i class="fa <?= View::e($row['type_icon'] ?? 'fa-file-o') ?>"></i></div>
                        <div class="file-preview-name"><?= View::e($name) ?></div>
                        <p class="fv-pending-tip">视频文件需审核通过后才能在线播放和下载，请等待审核通过。</p>
                    </div>
                    <?php elseif ($fileType === 4 || $viewType === 'text'): ?>
                    <?php $previewText = is_array($textPreview) ? $textPreview : []; ?>
                    <div class="file-text-preview" id="file-text-preview" data-text-preview-url="<?= View::e((string) ($previewText['url'] ?? '')) ?>" data-text-preview-max-bytes="<?= (int) ($previewText['maxBytes'] ?? 0) ?>">
                        <?php if (empty($previewText['available'])): ?>
                        <div class="file-text-preview-state is-error"><i class="fa fa-exclamation-triangle"></i><span>文件较大（<?= View::e((string) ($previewText['sizeText'] ?? ($row['size_text'] ?? ''))) ?>），暂不支持在线预览，请下载后查看。</span></div>
                        <?php else: ?>
                        <div class="file-text-preview-state" data-text-preview-state><i class="fa fa-refresh fa-spin"></i><span>正在加载文本内容...</span></div>
                        <pre class="file-text-preview-content" data-text-preview-content hidden></pre>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <div class="file-preview-area">
                        <div class="file-preview-icon"><i class="fa <?= View::e($row['type_icon'] ?? 'fa-file-o') ?>"></i></div>
                        <div class="file-preview-name"><?= View::e($name) ?></div>
                        <div class="file-preview-size"><?= View::e($row['size_text'] ?? '') ?></div>
                        <?php if ($officeUrl !== ''): ?>
                        <div class="file-preview-actions">
                            <a href="<?= View::e($officeUrl) ?>" class="cb-btn cb-btn-alt-secondary" target="_blank"><i class="fa fa-eye cb-icon-muted"></i><span>在线预览</span></a>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="cb-block">
                <div class="file-tabs" role="tablist">
                    <button type="button" class="file-tab active" data-tab="link" role="tab"><i class="fa fa-link"></i><span>文件链接</span></button>
                    <button type="button" class="file-tab" data-tab="code" role="tab"><i class="fa fa-code"></i><span>代码调用</span></button>
                    <button type="button" class="file-tab" data-tab="info" role="tab"><i class="fa fa-info-circle"></i><span>文件详情</span></button>
                    <?php if ($isMine): ?><button type="button" class="file-tab" data-tab="manager" role="tab"><i class="fa fa-sliders"></i><span>管理</span></button><?php endif; ?>
                </div>

                <div class="cb-block-body">
                    <div class="tab-content-pane active" id="tab-link">
                        <?php if ($isQuotaExceeded): ?>
                        <div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p><?= View::e($quotaMessage) ?>，外链分享已失效。</p></div>
                        <?php elseif (!$directShareEnabled && !$normalShareEnabled): ?>
                        <div class="link-share-empty<?= $isMine ? ' is-clickable' : '' ?>"<?php if ($isMine): ?> role="button" tabindex="0" data-file-share-settings="<?= (int) ($row['id'] ?? 0) ?>"<?php endif; ?>>
                            <div class="link-share-empty-icon"><i class="fa fa-share-alt"></i></div>
                            <p class="link-share-empty-title">该文件尚未被分享</p>
                            <p class="link-share-empty-desc"><?= $isMine ? '开启文件直链或普通链接后，可在此处复制对应链接。' : '该文件暂无公开分享链接。' ?></p>
                            <?php if ($isMine): ?>
                            <span class="link-share-empty-action"><i class="fa fa-sliders"></i><span>设置分享</span></span>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <?php if ($directShareEnabled): ?>
                        <div class="link-input-group">
                            <label for="link1">文件直链</label>
                            <input type="text" id="link1" readonly value="<?= View::e($data['downUrlAll'] ?? '') ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?= View::e($data['downUrlAll'] ?? '') ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php endif; ?>
                        <?php if ($normalShareEnabled): ?>
                        <div class="link-input-group">
                            <label for="link2">普通链接</label>
                            <input type="text" id="link2" readonly value="<?= View::e($data['shareUrl'] ?? '') ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?= View::e($data['shareUrl'] ?? '') ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="tab-content-pane" id="tab-code">
                        <?php if ($isQuotaExceeded): ?>
                        <div class="quota-error"><i class="fa fa-exclamation-triangle"></i><p><?= View::e($quotaMessage) ?>，代码调用已失效。</p></div>
                        <?php elseif (!$directShareEnabled): ?>
                        <div class="link-share-empty">
                            <div class="link-share-empty-icon"><i class="fa fa-code"></i></div>
                            <p class="link-share-empty-title">文件直链未开启</p>
                            <p class="link-share-empty-desc">开启文件直链后，可在此处获取播放器代码、HTML 代码与 UBB 代码。</p>
                        </div>
                        <?php else: ?>
                        <?php if ($htmlCode2 !== ''): ?>
                        <div class="link-input-group">
                            <label for="code1">播放器代码</label>
                            <input type="text" id="code1" readonly value="<?= View::e($htmlCode2) ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?= View::e($htmlCode2) ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php endif; ?>
                        <div class="link-input-group">
                            <label for="code2">HTML 代码</label>
                            <input type="text" id="code2" readonly value="<?= View::e($htmlCode) ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?= View::e($htmlCode) ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <div class="link-input-group">
                            <label for="code3">UBB 代码</label>
                            <input type="text" id="code3" readonly value="<?= View::e($ubbCode) ?>">
                            <button type="button" class="cb-btn cb-btn-alt-primary btn-copy" data-clipboard-text="<?= View::e($ubbCode) ?>"><i class="fa fa-copy"></i><span>复制</span></button>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="tab-content-pane" id="tab-info">
                        <div class="file-info-grid">
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-globe"></i> 上传者 IP</span>
                                <span class="value"><?= View::e($row['ip_masked'] ?? '') ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-clock-o"></i> 上传时间</span>
                                <span class="value"><?= View::e($row['addtime'] ?? '') ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-download"></i> 下载次数</span>
                                <span class="value"><?= (int) ($row['count'] ?? 0) ?></span>
                            </div>
                            <div class="file-info-item">
                                <span class="info-label"><i class="fa fa-hdd-o"></i> 文件大小</span>
                                <span class="value"><?= View::e(($row['size_text'] ?? '') . ' (' . (int) ($row['size'] ?? 0) . ' 字节)') ?></span>
                            </div>
                        </div>
                    </div>

                    <?php if ($isMine): ?>
                    <?php View::render('pages/file/manager_tab', $data); ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <aside class="fv-side">
            <section class="cb-block">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-exclamation-circle fv-side-title-icon"></i><span>温馨提示</span></h3>
                </div>
                <div class="cb-block-body fv-side-body">
                    <?= $ggFile ?>
                </div>
            </section>

            <?php if ((string) ($data['thisUrl'] ?? '') !== ''): ?>
            <section class="cb-block hidden-xs">
                <div class="cb-block-head">
                    <h3 class="cb-block-title"><i class="fa fa-qrcode fv-side-title-icon"></i><span>手机扫码下载</span></h3>
                </div>
                <div class="cb-block-body">
                    <div class="qrcode-wrapper">
                        <div class="qrcode-pad">
                            <div id="qrcode"></div>
                        </div>
                    </div>
                </div>
            </section>
            <?php endif; ?>
        </aside>
    </div>
</div>

<div id="folder-selector-tpl" class="folder-selector-tpl">
    <div class="folder-selector-body">
        <div class="folder-selector-bar">
            <span>当前位置: <strong id="fs-current-path">/</strong></span>
            <span class="folder-selector-actions">
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" data-folder-nav="parent">上一级</button>
                <button type="button" class="cb-btn cb-btn-alt-secondary cb-btn-sm" data-folder-nav="root">根目录</button>
            </span>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>

<script type="application/json" id="file-detail-config"><?= json_encode($detailConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php if ($playerConfig !== null): ?>
<script type="application/json" id="player-config"><?= json_encode($playerConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endif; ?>
<?php
};
