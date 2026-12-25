<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $csrf = (string) ($data['csrf'] ?? '');
    $storage = (string) ($conf['storage'] ?? '');
    $storageHidden = in_array($storage, ['local', 'sae'], true);
    $downHidden = (string) ($conf['downfile_type'] ?? '') !== '1';
?>
<div class="container">
    <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-database"></i></div>
            <h1>存储类型设置</h1>
        </div>
    </div>
    <div class="card storage-main-card">
        <div class="card-header">
            <h3><i class="fa fa-hdd-o"></i> 存储类型选择</h3>
        </div>
        <div class="card-body">
            <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">切换存储类型</label>
                        <select class="form-control" name="storage" id="storage_select" default="<?= View::e($storage) ?>">
                            <option value="local">本地存储</option>
                            <option value="oss">阿里云OSS</option>
                            <option value="qcloud">腾讯云COS</option>
                            <option value="obs">华为云OBS</option>
                            <option value="upyun">又拍云</option>
                            <option value="qiniu">七牛云</option>
                            <option value="rainyun">S3 兼容存储</option>
                            <?php if (defined('SAE_ACCESSKEY')): ?>
                            <option value="sae">SaeStorage</option>
                            <?php endif; ?>
                        </select>
                        <div class="alert alert-warning storage-warning">
                            <i class="fa fa-exclamation-triangle"></i>
                            <span>已有文件的情况下请勿随意变更存储类型，否则之前上传的文件全部无法下载！</span>
                        </div>
                    </div>
                </div>
                <div id="cloud_stor" class="cloud-storage-options<?= $storageHidden ? ' admin-hidden' : '' ?>">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">文件上传方式</label>
                            <select class="form-control" name="uploadfile_type" default="<?= View::e((string) ($conf['uploadfile_type'] ?? '')) ?>">
                                <option value="0">网站中转</option>
                                <option value="1">直接链接</option>
                            </select>
                            <span class="help-text">网站中转：上传文件先经过本站服务器，然后上传到云存储<br>直接链接：文件直接上传到云存储，不经过本站服务器，上传速度更快</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">文件下载方式</label>
                            <select class="form-control" name="downfile_type" id="downfile_type" default="<?= View::e((string) ($conf['downfile_type'] ?? '')) ?>">
                                <option value="0">网站中转</option>
                                <option value="1">直接链接</option>
                            </select>
                            <span class="help-text">网站中转：下载文件经过本站服务器中转<br>直接链接：需支付流量费用，下载速度更快</span>
                        </div>
                    </div>
                    <div id="downfile_type_form" class="form-row<?= $downHidden ? ' admin-hidden' : '' ?>">
                        <div class="form-group">
                            <label class="form-label">文件下载域名</label>
                            <div class="input-group domain-input-group">
                                <select class="form-control protocol-select" name="downfile_protocol" default="<?= View::e((string) ($conf['downfile_protocol'] ?? '')) ?>">
                                    <option value="0">http://</option>
                                    <option value="1">https://</option>
                                </select>
                                <input type="text" class="form-control" name="downfile_domain" value="<?= View::e($conf['downfile_domain'] ?? '') ?>" placeholder="留空则使用云存储默认域名"/>
                            </div>
                            <span class="help-text">填写Bucket绑定的域名，也可使用CDN域名</span>
                        </div>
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
    <div class="provider-section-heading">
        <h2>存储服务配置</h2>
        <span id="active-storage-name"></span>
    </div>
    <div class="storage-providers">
        <?php View::render('admin/pages/settings/storage_local', $data); ?>
        <?php View::render('admin/pages/settings/storage_other', $data); ?>
    </div>
</div>
<?php
};
