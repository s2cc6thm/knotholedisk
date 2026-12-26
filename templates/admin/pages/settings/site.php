<?php

declare(strict_types=1);

use KnotholeDisk\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-globe"></i> 网站基本信息</h3>
            </div>
            <div class="card-body">
                <form method="post" class="settings-form" data-settings-form>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">网站标题</label>
                            <input type="text" name="title" value="<?= View::e($conf['title'] ?? '') ?>" class="form-control" required placeholder="请输入网站标题"/>
                            <span class="help-text">显示在浏览器标签页和网站头部的标题</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">网站标题图标（可选）</label>
                            <input type="text" name="site_icon" value="<?= View::e($conf['site_icon'] ?? '') ?>" class="form-control" placeholder="留空则不显示，例如 fa-cloud" pattern="fa-[a-z0-9-]+"/>
                            <span class="help-text">填写 Font Awesome 4.7 图标名，例如 fa-cloud；留空则不显示</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">管理员 QQ</label>
                            <input type="text" name="admin_qq" value="<?= View::e($conf['admin_qq'] ?? '') ?>" class="form-control" placeholder="填写管理员 QQ 号" inputmode="numeric" pattern="[0-9]{5,12}" maxlength="12"/>
                            <span class="help-text">用于消息列表和聊天窗口中显示管理员 QQ 头像，留空则使用默认头像</span>
                        </div>
                    </div>
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">关键字</label>
                            <input type="text" name="keywords" value="<?= View::e($conf['keywords'] ?? '') ?>" class="form-control" placeholder="多个关键词用逗号分隔"/>
                            <span class="help-text">用于SEO优化，提高搜索引擎收录</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">网站描述</label>
                            <input type="text" name="description" value="<?= View::e($conf['description'] ?? '') ?>" class="form-control" placeholder="简短的网站描述"/>
                            <span class="help-text">显示在搜索引擎结果中的网站简介</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">禁止访问IP</label>
                            <textarea class="form-control" name="blackip" rows="3" placeholder="多个IP用|隔开"><?= View::e($conf['blackip'] ?? '') ?></textarea>
                            <span class="help-text">被列入黑名单的IP将无法访问网站，多个IP用 | 分隔</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">首页公告</label>
                            <textarea class="form-control" name="home_notice" rows="3" placeholder="支持HTML代码，不填写则不显示"><?= View::e($conf['home_notice'] ?? '') ?></textarea>
                            <span class="help-text">显示在网站首页顶部的公告内容，支持HTML格式</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">游客中心公告</label>
                            <textarea class="form-control" name="guest_notice" rows="5" placeholder="支持HTML代码，不填写则不显示"><?= View::e($conf['guest_notice'] ?? '') ?></textarea>
                            <span class="help-text">显示在游客中心页面，支持HTML格式</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">文件查看页公告</label>
                            <textarea class="form-control" name="file_notice" rows="3" placeholder="支持HTML代码，不填写则不显示"><?= View::e($conf['file_notice'] ?? '') ?></textarea>
                            <span class="help-text">显示在文件查看页面的公告内容</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">统计代码</label>
                            <textarea class="form-control" name="analytics_code" rows="3" placeholder="百度统计、Google Analytics等代码"><?= View::e($conf['analytics_code'] ?? '') ?></textarea>
                            <span class="help-text">第三方网站统计工具的JS代码，将自动插入到页面底部</span>
                        </div>
                    </div>
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">文件搜索功能</label>
                            <select class="form-control" name="filesearch" default="<?= View::e((string) ($conf['filesearch'] ?? '')) ?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">是否允许用户在网站上搜索文件</span>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </form>
            </div>
        </div>
<?php
};
