<?php

declare(strict_types=1);

use RainbowDrive\Core\Auth;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $csrfToken = (string) ($data['csrfToken'] ?? '');
    $selectedFolderId = (int) ($data['selectedFolderId'] ?? 0);
    $folderOptions = is_array($data['folderOptions'] ?? null) ? $data['folderOptions'] : [];
    $uploadRedirect = (string) ($data['uploadRedirect'] ?? 'tour/index.php');
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-pulse cb-bubble-pos-2"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-cloud-upload"></i> 文件直传工作台</span>
            <h1>上传文件</h1>
            <p>支持拖拽文件或文件夹、点击选择或 Ctrl+V 粘贴文件，自动分片上传与秒传去重。</p>
        </div>
    </div>
</section>

<div class="upload-page">
    <input type="hidden" id="csrf_token" value="<?= View::e($csrfToken) ?>">

    <section class="upload-panel">
        <div class="upload-panel-head">
            <?php if (Auth::isUser()): ?>
            <label class="ul-field">
                <span class="ul-field-label">上传到</span>
                <select class="ul-select" id="folder_id">
                    <?php foreach ($folderOptions as $option): ?>
                    <option value="<?= (int) ($option['id'] ?? 0) ?>"<?= (int) ($option['id'] ?? 0) === $selectedFolderId ? ' selected' : '' ?>><?= View::e($option['name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
            <label class="ul-toggle">
                <input type="checkbox" id="show-home-chk" checked>
                <span class="ul-toggle-track"></span>
                <span class="ul-toggle-text">在首页显示</span>
            </label>
            <div class="ul-actions">
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-clear">
                    <i class="fa fa-trash-o"></i> 清除已完成
                </button>
                <button type="button" class="ul-btn ul-btn--primary" id="btn-start">
                    <i class="fa fa-cloud-upload"></i> 开始上传
                </button>
            </div>
        </div>

        <div id="drop-zone" class="ul-drop-zone" role="group" aria-label="选择或拖入要上传的文件和文件夹">
            <span class="drop-zone-icon"><i class="fa fa-cloud-upload"></i></span>
            <strong class="drop-zone-title">拖拽文件或文件夹到这里</strong>
            <span class="drop-zone-text">或点击下方按钮选择文件、文件夹，支持批量上传</span>
            <div class="drop-zone-actions">
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-pick-files">
                    <i class="fa fa-file-o"></i> 选择文件
                </button>
                <button type="button" class="ul-btn ul-btn--ghost" id="btn-pick-folder">
                    <i class="fa fa-folder-open-o"></i> 选择文件夹
                </button>
            </div>
            <span class="drop-zone-hint"><kbd>Ctrl</kbd> + <kbd>V</kbd> 直接粘贴上传</span>
            <input type="file" id="file-input" multiple hidden>
            <input type="file" id="folder-input" webkitdirectory directory multiple hidden>
        </div>
    </section>

    <section class="queue-panel">
        <div class="queue-head">
            <h2 class="queue-title">上传队列 <span class="queue-count" id="queue-count">0</span></h2>
            <span class="queue-summary" id="queue-summary"></span>
        </div>
        <ul class="queue-list" id="upload-file-list">
            <li class="queue-empty">
                <i class="fa fa-inbox"></i>
                <strong>暂无上传任务</strong>
                <span>拖入文件或点击上方区域开始</span>
            </li>
        </ul>
    </section>

    <div class="upload-mobile-bar">
        <button type="button" class="ul-btn ul-btn--ghost" id="btn-clear-bottom">
            <i class="fa fa-trash-o"></i> 清除已完成
        </button>
        <button type="button" class="ul-btn ul-btn--primary" id="btn-start-bottom">
            <i class="fa fa-cloud-upload"></i> 开始上传
        </button>
    </div>
</div>

<script type="application/json" id="upload-page-config"><?= json_encode(['redirect' => $uploadRedirect], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php
};
