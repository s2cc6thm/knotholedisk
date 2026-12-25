<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
?>
<div class="provider-card" id="card_local">
    <div class="provider-header">
        <div class="provider-icon local">
            <i class="fa fa-server"></i>
        </div>
        <div class="provider-info">
            <h4>本地存储</h4>
            <p>将文件存储在服务器本地磁盘</p>
        </div>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">本地存储路径</label>
                    <input type="text" name="filepath" value="<?= View::e($conf['filepath'] ?? '') ?>" class="form-control" placeholder="默认存储在网站file目录"/>
                    <span class="help-text">不填写则默认存储在网站file目录下，如需填写，只能填写以服务器根目录/开始的绝对路径</span>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fa fa-save"></i> 保存
                </button>
            </div>
        </form>
    </div>
</div>
<?php if (defined('SAE_ACCESSKEY')): ?>
<div class="provider-card" id="card_sae">
    <div class="provider-header">
        <div class="provider-icon sae">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>SaeStorage</h4>
            <p>新浪云存储服务</p>
        </div>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">SAE Storage名称</label>
                    <input type="text" name="storagename" value="<?= View::e($conf['storagename'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fa fa-save"></i> 保存
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<div class="provider-card" id="card_oss">
    <div class="provider-header">
        <div class="provider-icon oss">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>阿里云OSS</h4>
            <p>阿里云对象存储服务</p>
        </div>
        <a href="https://www.aliyun.com/product/oss?userCode=1cyrqim7" target="_blank" rel="noreferrer" class="provider-link">
            <i class="fa fa-external-link"></i> 开通地址
        </a>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">AccessKey Id</label>
                    <input type="text" name="oss_ak" value="<?= View::e($conf['oss_ak'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">AccessKey Secret</label>
                    <input type="text" name="oss_sk" value="<?= View::e($conf['oss_sk'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">OSS EndPoint</label>
                    <input type="text" name="oss_endpoint" value="<?= View::e($conf['oss_endpoint'] ?? '') ?>" class="form-control" placeholder="如：oss-cn-hangzhou.aliyuncs.com"/>
                </div>
                <div class="form-group">
                    <label class="form-label">OSS Bucket</label>
                    <input type="text" name="oss_bucket" value="<?= View::e($conf['oss_bucket'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fa fa-save"></i> 保存
                </button>
            </div>
        </form>
    </div>
</div>
<div class="provider-card" id="card_qcloud">
    <div class="provider-header">
        <div class="provider-icon qcloud">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>腾讯云COS</h4>
            <p>腾讯云对象存储服务</p>
        </div>
        <a href="https://cloud.tencent.com/act/cps/redirect?redirect=10042&cps_key=11eaac2f518cd09a6288f4b1912228b8" target="_blank" rel="noreferrer" class="provider-link">
            <i class="fa fa-external-link"></i> 开通地址
        </a>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">SecretId</label>
                    <input type="text" name="qcloud_id" value="<?= View::e($conf['qcloud_id'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">SecretKey</label>
                    <input type="text" name="qcloud_key" value="<?= View::e($conf['qcloud_key'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">存储桶地域</label>
                    <input type="text" name="qcloud_region" value="<?= View::e($conf['qcloud_region'] ?? '') ?>" class="form-control" placeholder="如：ap-shanghai"/>
                </div>
                <div class="form-group">
                    <label class="form-label">存储桶名称</label>
                    <input type="text" name="qcloud_bucket" value="<?= View::e($conf['qcloud_bucket'] ?? '') ?>" class="form-control" placeholder="格式：BucketName-APPID"/>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fa fa-save"></i> 保存
                </button>
            </div>
        </form>
    </div>
</div>
<?php
};
