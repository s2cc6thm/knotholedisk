<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $action = (string) ($data['action'] ?? 'add');
    $user = is_array($data['user'] ?? null) ? $data['user'] : null;
    $storageMb = (float) ($data['storageMb'] ?? 0);
    $trafficMb = (float) ($data['trafficMb'] ?? 0);
    $csrf = (string) ($data['csrf'] ?? '');
    $isAdd = $action === 'add';
    $enableChecked = $user === null || intval($user['enable'] ?? 0) === 1;
?>
<div class="container">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon">
                <i class="fa <?= $isAdd ? 'fa-user-plus' : 'fa-pencil' ?>"></i>
            </div>
            <h1><?= $isAdd ? '添加用户' : '编辑用户' ?></h1>
        </div>
        <div class="page-actions">
            <a href="./user.php" class="btn btn-secondary"><i class="fa fa-arrow-left"></i> 返回列表</a>
        </div>
    </div>
    <div class="form-section">
        <form method="post" action="" class="edit-form">
            <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
            <div class="form-grid">
                <div class="form-card">
                    <div class="form-card-header">
                        <i class="fa fa-user"></i>
                        <span>基本信息</span>
                    </div>
                    <div class="form-card-body">
                        <div class="form-group">
                            <label for="username">用户名 <span class="required">*</span></label>
                            <input type="text" class="form-control" id="username" name="username" value="<?= View::e($user['username'] ?? '') ?>" <?= $isAdd ? '' : 'readonly' ?> required>
                            <?php if (!$isAdd): ?>
                            <small class="form-text text-muted">用户名不可修改</small>
                            <?php endif; ?>
                        </div>
                        <div class="form-group">
                            <label for="nickname">昵称</label>
                            <input type="text" class="form-control" id="nickname" name="nickname" value="<?= View::e($user['nickname'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="email">邮箱</label>
                            <input type="email" class="form-control" id="email" name="email" value="<?= View::e($user['email'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label for="password">密码 <?php if ($isAdd): ?><span class="required">*</span><?php else: ?><small>(不填则不修改)</small><?php endif; ?></label>
                            <input type="password" class="form-control" id="password" name="password" <?= $isAdd ? 'required' : '' ?>>
                        </div>
                        <div class="form-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="enable" value="1" <?= $enableChecked ? 'checked' : '' ?>>
                                <span>账号状态正常</span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="form-card">
                    <div class="form-card-header">
                        <i class="fa fa-database"></i>
                        <span>配额设置</span>
                    </div>
                    <div class="form-card-body">
                        <div class="form-group">
                            <label for="level">用户等级</label>
                            <input type="number" class="form-control" id="level" name="level" value="<?= intval($user['level'] ?? 0) ?>" min="0">
                            <small class="form-text text-muted">0 为普通用户</small>
                        </div>
                        <div class="form-group">
                            <label for="u_storage_quota">额外存储配额 (MB)</label>
                            <input type="number" class="form-control" id="u_storage_quota" name="u_storage_quota" value="<?= View::e((string) $storageMb) ?>" min="0" step="0.01">
                        </div>
                        <div class="form-group">
                            <label for="u_traffic_quota">额外流量配额 (MB)</label>
                            <input type="number" class="form-control" id="u_traffic_quota" name="u_traffic_quota" value="<?= View::e((string) $trafficMb) ?>" min="0" step="0.01">
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <i class="fa fa-save"></i> <?= $isAdd ? '添加用户' : '保存修改' ?>
                </button>
                <a href="./user.php" class="btn btn-secondary">
                    <i class="fa fa-times"></i> 取消
                </a>
            </div>
        </form>
    </div>
</div>
<?php
};
