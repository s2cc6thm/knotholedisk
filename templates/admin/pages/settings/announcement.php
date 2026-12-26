<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $action = (string) ($data['action'] ?? 'list');
    $announcements = is_array($data['announcements'] ?? null) ? $data['announcements'] : [];
    $editItem = is_array($data['editItem'] ?? null) ? $data['editItem'] : null;
    $isEdit = $editItem !== null;
    $csrf = (string) ($data['csrf'] ?? '');
    $startTimeValue = $isEdit && !empty($editItem['start_time']) ? date('Y-m-d\TH:i', (int) strtotime((string) $editItem['start_time'])) : '';
    $endTimeValue = $isEdit && !empty($editItem['end_time']) ? date('Y-m-d\TH:i', (int) strtotime((string) $editItem['end_time'])) : '';
?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-bullhorn"></i> 公告列表</h3>
                <a href="./set.php?mode=announcement&action=add" class="btn btn-primary btn-sm">
                    <i class="fa fa-plus"></i> 添加公告
                </a>
            </div>
            <div class="card-body">
                <?php if ($action === 'list'): ?>
                <div class="announcement-list">
                    <div class="table-responsive-wrapper">
                        <table class="data-table">
                        <thead>
                            <tr>
                                <th width="50">ID</th>
                                <th width="60">排序</th>
                                <th>标题</th>
                                <th width="100">类型</th>
                                <th width="80">状态</th>
                                <th width="160">创建时间</th>
                                <th width="200">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($announcements as $item): ?>
                            <tr>
                                <td data-label="ID"><?= intval($item['id'] ?? 0) ?></td>
                                <td data-label="排序"><?= intval($item['sort'] ?? 0) ?></td>
                                <td data-label="标题"><span class="announcement-title"><?= View::e($item['title'] ?? '') ?></span></td>
                                <td data-label="类型">
                                    <?php if (intval($item['type'] ?? 0) === 1): ?>
                                    <span class="badge badge-info">普通</span>
                                    <?php elseif (intval($item['type'] ?? 0) === 2): ?>
                                    <span class="badge badge-warning">重要</span>
                                    <?php else: ?>
                                    <span class="badge badge-danger">紧急</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="状态">
                                    <?php if (intval($item['status'] ?? 0) === 1): ?>
                                    <span class="badge badge-success">启用</span>
                                    <?php else: ?>
                                    <span class="badge badge-default">禁用</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="创建时间"><?= View::e($item['create_time'] ?? '') ?></td>
                                <td class="col-ann-actions" data-label="操作">
                                    <a href="./set.php?mode=announcement&action=edit&id=<?= intval($item['id'] ?? 0) ?>" class="btn btn-xs btn-info"><i class="fa fa-edit"></i> 编辑</a>
                                    <button type="button" class="btn btn-xs <?= intval($item['status'] ?? 0) === 1 ? 'btn-warning' : 'btn-success' ?>" data-announcement-toggle="<?= intval($item['id'] ?? 0) ?>" data-announcement-status="<?= intval($item['status'] ?? 0) === 1 ? 0 : 1 ?>"><i class="fa fa-<?= intval($item['status'] ?? 0) === 1 ? 'pause' : 'play' ?>"></i> <?= intval($item['status'] ?? 0) === 1 ? '禁用' : '启用' ?></button>
                                    <button type="button" class="btn btn-xs btn-danger" data-announcement-delete="<?= intval($item['id'] ?? 0) ?>"><i class="fa fa-trash"></i> 删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if ($announcements === []): ?>
                            <tr class="empty-row">
                                <td colspan="7">
                                    <div class="empty-state">
                                        <div class="empty-state-icon"><i class="fa fa-bullhorn"></i></div>
                                        <h3>还没有公告</h3>
                                        <p>点击右上角「添加公告」发布第一条通知</p>
                                    </div>
                                </td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                        </table>
                    </div>
                </div>
                <?php else: ?>
                <form action="./set.php?mode=announcement" method="post" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>"/>
                    <input type="hidden" name="do" value="<?= View::e($action) ?>"/>
                    <?php if ($isEdit): ?>
                    <input type="hidden" name="id" value="<?= intval($editItem['id'] ?? 0) ?>"/>
                    <?php endif; ?>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告标题 <span class="required">*</span></label>
                            <input type="text" name="title" value="<?= $isEdit ? View::e($editItem['title'] ?? '') : '' ?>" class="form-control" required placeholder="请输入公告标题"/>
                        </div>
                    </div>
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">公告类型</label>
                            <select class="form-control" name="type">
                                <option value="1" <?= $isEdit && intval($editItem['type'] ?? 0) === 1 ? 'selected' : '' ?>>普通公告</option>
                                <option value="2" <?= $isEdit && intval($editItem['type'] ?? 0) === 2 ? 'selected' : '' ?>>重要公告</option>
                                <option value="3" <?= $isEdit && intval($editItem['type'] ?? 0) === 3 ? 'selected' : '' ?>>紧急公告</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">排序权重</label>
                            <input type="number" name="sort" value="<?= $isEdit ? intval($editItem['sort'] ?? 0) : '0' ?>" class="form-control" placeholder="数值越大越靠前"/>
                            <span class="help-text">数值越大，公告显示越靠前</span>
                        </div>
                    </div>
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">开始时间</label>
                            <input type="datetime-local" name="start_time" value="<?= View::e($startTimeValue) ?>" class="form-control"/>
                            <span class="help-text">留空表示立即显示</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">结束时间</label>
                            <input type="datetime-local" name="end_time" value="<?= View::e($endTimeValue) ?>" class="form-control"/>
                            <span class="help-text">留空表示永不过期</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告内容（支持HTML）</label>
                            <textarea class="form-control" name="content" rows="8" placeholder="支持HTML代码"><?= $isEdit ? View::e($editItem['content'] ?? '') : '' ?></textarea>
                            <span class="help-text">支持HTML标签，可用于添加链接、样式等</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">状态</label>
                            <select class="form-control" name="status">
                                <option value="1" <?= !$isEdit || intval($editItem['status'] ?? 0) === 1 ? 'selected' : '' ?>>启用</option>
                                <option value="0" <?= $isEdit && intval($editItem['status'] ?? 0) === 0 ? 'selected' : '' ?>>禁用</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> <?= $action === 'add' ? '添加公告' : '保存修改' ?>
                        </button>
                        <a href="./set.php?mode=announcement" class="btn btn-default">
                            <i class="fa fa-arrow-left"></i> 返回列表
                        </a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
<?php
};
