<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $csrf = (string) ($data['csrfToken'] ?? '');
?>
<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate cb-bubble-pos-1"></span>
    <span class="cb-bubble cb-bg-info cb-bubble-pos-2"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance cb-bubble-pos-5"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-cloud"></i> 文件管理</span>
            <h1 id="drive-title">我的网盘</h1>
            <p>文件、文件夹与共享内容都在这里统一管理，长按列表左侧拖动点可上下排序。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip">当前目录 <b id="drive-total">0</b> 项</span>
        </div>
    </div>
</section>
<div id="drive-ui-v2">
    <input type="hidden" id="csrf_token" value="<?= View::e($csrf) ?>">
    <div id="quota-alert" class="quota-alert"><i class="fa fa-exclamation-triangle"></i><span id="quota-msg"></span></div>
    <main class="drive-main">
        <div class="drive-toolbar">
            <div class="drive-toolbar-group">
                <div id="batch-actions">
                    <button class="btn-disk" data-drive-command="batch-copy"><i class="fa fa-copy"></i>复制</button>
                    <button class="btn-disk" data-drive-command="batch-move"><i class="fa fa-arrows"></i>移动</button>
                    <button class="btn-disk btn-disk-danger" data-drive-command="batch-delete"><i class="fa fa-trash"></i>删除</button>
                </div>
            </div>
            <div class="drive-toolbar-group">
                <button class="drive-tool" data-drive-command="search"><i class="fa fa-search"></i>搜索</button>
                <button class="drive-tool" data-drive-command="refresh"><i class="fa fa-refresh"></i>刷新</button>
                <button class="drive-tool drive-tool-add" type="button" data-drive-command="add" aria-label="添加文件"><i class="fa fa-plus"></i>添加</button>
            </div>
        </div>
        <nav class="drive-path" id="breadcrumb" aria-label="文件路径"><a href="#" data-drive-command="home"><i class="fa fa-home"></i> 根目录</a></nav>
        <table class="disk-table">
            <thead>
                <tr><th><input type="checkbox" id="check-all" class="item-checkbox" aria-label="全选"></th><th>名称</th><th>大小</th><th>修改时间</th><th>操作</th></tr>
            </thead>
            <tbody id="file-list-body"><tr class="loading-row"><td colspan="5"><div class="empty-state is-loading"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i><p>加载中...</p></div></td></tr></tbody>
        </table>
    </main>
</div>
<div class="drive-selection-bar" id="selection-action-bar" hidden aria-label="已选项目操作">
    <div class="drive-selection-count"><span id="selected-item-count">0</span> 项已选</div>
    <button type="button" class="drive-selection-action" data-drive-command="share-selected"><i class="fa fa-share-alt"></i><span>分享</span></button>
    <button type="button" class="drive-selection-action" data-drive-command="download-selected"><i class="fa fa-download"></i><span>下载</span></button>
    <button type="button" class="drive-selection-action" data-drive-command="batch-move"><i class="fa fa-arrows"></i><span>移动</span></button>
    <button type="button" class="drive-selection-action danger" data-drive-command="batch-delete"><i class="fa fa-trash"></i><span>删除</span></button>
    <button type="button" class="drive-selection-action" data-drive-command="more-selected"><i class="fa fa-ellipsis-h"></i><span>更多</span></button>
</div>
<button class="drive-fab" type="button" data-drive-command="add" aria-label="添加文件" aria-haspopup="dialog" title="添加文件"><i class="fa fa-plus"></i></button>
<div class="drive-add-dialog" id="add-file-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="add-file-title" data-drive-backdrop="add">
    <div class="drive-add-card">
        <div class="drive-add-head">
            <div><h2 id="add-file-title">添加文件</h2><p>选择要执行的操作</p></div>
            <button class="drive-dialog-close" type="button" data-drive-command="close-add-dialog" aria-label="关闭">×</button>
        </div>
        <div class="drive-add-options">
            <button class="drive-add-option" type="button" data-drive-command="open-upload"><span class="drive-add-icon"><i class="fa fa-cloud-upload"></i></span><span><strong>上传文件/文件夹</strong><small>进入上传页，选择文件或整个文件夹</small></span></button>
            <button class="drive-add-option" type="button" data-drive-command="create-folder"><span class="drive-add-icon"><i class="fa fa-folder-o"></i></span><span><strong>新建文件夹</strong><small>在当前目录创建文件夹</small></span></button>
            <button class="drive-add-option" type="button" data-drive-command="transfer"><span class="drive-add-icon"><i class="fa fa-download"></i></span><span><strong>转存文件</strong><small>通过链接保存文件或文件夹</small></span></button>
        </div>
    </div>
</div>
<div class="context-menu-modern" id="context-menu">
    <ul>
        <li data-drive-menu="rename"><i class="fa fa-edit"></i> 重命名</li>
        <li data-drive-menu="move"><i class="fa fa-arrows"></i> 移动到</li>
        <li data-drive-menu="copy" id="menu-copy"><i class="fa fa-copy"></i> 复制到</li>
        <li data-drive-menu="toggle_hide" id="menu-hide"><i class="fa fa-eye-slash"></i> 隐藏/显示</li>
        <li data-drive-menu="password" id="menu-pwd"><i class="fa fa-lock"></i> 设置密码</li>
        <li data-drive-menu="share" id="menu-share"><i class="fa fa-share-alt"></i> 分享</li>
        <li class="danger" data-drive-menu="delete"><i class="fa fa-trash"></i> 删除</li>
    </ul>
</div>
<div class="drive-manage-dialog" id="drive-manage-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="drive-manage-title" data-drive-backdrop="manage">
    <div class="drive-manage-card">
        <div class="drive-manage-head">
            <div class="drive-manage-identity">
                <span class="drive-manage-icon" id="drive-manage-icon"><i class="fa fa-sliders"></i></span>
                <div class="drive-manage-titles">
                    <h2 id="drive-manage-title">管理项目</h2>
                    <p id="drive-manage-name"></p>
                    <span class="drive-manage-state" id="drive-manage-state" hidden></span>
                </div>
            </div>
            <button type="button" class="drive-dialog-close" aria-label="关闭管理弹窗" data-drive-command="close-manage-dialog"><i class="fa fa-times"></i></button>
        </div>
        <div class="drive-manage-list" id="drive-manage-list"></div>
    </div>
</div>
<div id="folder-selector-tpl" class="drive-folder-selector-source">
    <div class="drive-folder-selector-pane">
        <div class="drive-folder-selector-bar">
            当前位置: <span id="fs-current-path">/</span>
            <button type="button" class="btn btn-xs btn-default pull-right" data-folder-nav="root">根目录</button>
            <button type="button" class="btn btn-xs btn-default pull-right drive-folder-selector-prev" data-folder-nav="parent">上一级</button>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>
<?php
};
