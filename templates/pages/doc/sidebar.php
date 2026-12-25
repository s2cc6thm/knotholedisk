<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $modules = is_array($data['modules'] ?? null) ? $data['modules'] : [];
?>
        <aside class="api-sidebar">
            <div class="sidebar-title">接口目录</div>
            <ul class="sidebar-nav">
                <li><a href="#overview"><i class="fa fa-info-circle"></i> 概述与接入方式</a></li>
                <li><a href="#request"><i class="fa fa-paper-plane"></i> 请求规范</a></li>
                <li><a href="#response"><i class="fa fa-exchange"></i> 响应与错误码</a></li>
                <li><a href="#flows"><i class="fa fa-credit-card"></i> 上传与支付流程</a></li>
                <li><a href="#objects"><i class="fa fa-cube"></i> 公共对象说明</a></li>
                <li class="sidebar-divider"></li>
                <?php foreach ($modules as $moduleCode => $moduleMeta): ?>
                <li><a href="#module-<?= View::e($moduleCode) ?>"><i class="fa fa-folder-o"></i> <?= View::e($moduleMeta['title'] ?? '') ?></a></li>
                <?php endforeach; ?>
            </ul>
        </aside>
<?php
};
