<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $row = is_array($data['row'] ?? null) ? $data['row'] : [];
    $name = (string) ($row['name'] ?? '');
    $isPaid = !empty($data['isPaid']);
    $isHidden = (int) ($row['hide'] ?? 0) === 1;
    $isLoggedIn = !empty($data['isLoggedIn']);
    $fileId = (int) ($row['id'] ?? 0);
?>
<div class="tab-content-pane" id="tab-manager">
    <input type="hidden" id="hash" name="hash" value="<?= View::e($row['hash'] ?? '') ?>">
    <input type="hidden" id="csrf_token" name="csrf_token" value="<?= View::e($data['csrfToken'] ?? '') ?>">
    <?php if (!$isLoggedIn): ?>
    <div class="manage-login-tip" role="note">
        <div class="manage-login-tip-text">
            <i class="fa fa-info-circle"></i>
            <span>当前为访客模式，移动、复制和付费查看需登录后使用。</span>
        </div>
        <a href="../user/login.php" class="cb-btn cb-btn-alt-primary cb-btn-sm">去登录</a>
    </div>
    <?php endif; ?>
    <div class="manage-actions">
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-edit"></i></div>
                <div class="manage-action-text">
                    <h4>重命名</h4>
                    <p>修改文件名称</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-rename="<?= $fileId ?>" data-file-name="<?= View::e($name) ?>">改名</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-folder-open-o"></i></div>
                <div class="manage-action-text">
                    <h4>移动到</h4>
                    <p>移动文件到其他文件夹</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-move="<?= $fileId ?>"<?= $isLoggedIn ? '' : ' disabled data-requires-login="1" title="登录后可用"' ?>>移动</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-copy"></i></div>
                <div class="manage-action-text">
                    <h4>复制到</h4>
                    <p>复制文件到其他文件夹</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-copy="<?= $fileId ?>"<?= $isLoggedIn ? '' : ' disabled data-requires-login="1" title="登录后可用"' ?>>复制</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa <?= $isPaid ? 'fa-lock' : ($isHidden ? 'fa-eye' : 'fa-eye-slash') ?>"></i></div>
                <div class="manage-action-text">
                    <h4><?= $isPaid ? '已隐藏（付费文件）' : ($isHidden ? '取消隐藏' : '隐藏文件') ?></h4>
                    <p><?= $isPaid ? '付费文件不在文件广场展示，取消付费后自动恢复显示' : ('在文件广场公共列表中' . ($isHidden ? '显示' : '隐藏') . '该文件') ?></p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-toggle-hide="<?= $fileId ?>"<?= $isPaid ? ' disabled' : '' ?>><?= $isPaid ? '已隐藏' : ($isHidden ? '显示' : '隐藏') ?></button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-lock"></i></div>
                <div class="manage-action-text">
                    <h4>密码保护</h4>
                    <p>设置或修改访问密码</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-password="<?= $fileId ?>">设置</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-share-alt"></i></div>
                <div class="manage-action-text">
                    <h4>分享设置</h4>
                    <p>管理直链、普通链接、时效与公告</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-share="<?= $fileId ?>">设置</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon"><i class="fa fa-yen"></i></div>
                <div class="manage-action-text">
                    <h4>付费查看</h4>
                    <p>当前：<?= $isPaid ? '¥' . number_format((float) ($data['payPrice'] ?? 0), 2) . '，查看和下载需支付' : '免费' ?></p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-primary cb-btn-sm" data-file-price="1"<?= $isLoggedIn ? '' : ' disabled data-requires-login="1" title="登录后可用"' ?>>设置</button>
        </div>
        <div class="manage-action-item">
            <div class="manage-action-info">
                <div class="manage-action-icon danger"><i class="fa fa-trash"></i></div>
                <div class="manage-action-text">
                    <h4 class="is-danger">删除文件</h4>
                    <p>永久删除该文件</p>
                </div>
            </div>
            <button type="button" class="cb-btn cb-btn-alt-danger cb-btn-sm" data-file-delete="1">删除</button>
        </div>
    </div>
</div>
<?php
};
