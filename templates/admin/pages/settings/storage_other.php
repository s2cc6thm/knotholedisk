<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
    $s3Endpoint = (string) ($conf['rainyun_endpoint'] ?? '');
    if ($s3Endpoint === 's3.rainyun.com' && empty($conf['rainyun_ak']) && empty($conf['rainyun_sk']) && empty($conf['rainyun_bucket'])) {
        $s3Endpoint = '';
    }
?>
<div class="provider-card" id="card_obs">
    <div class="provider-header">
        <div class="provider-icon obs">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>华为云OBS</h4>
            <p>华为云对象存储服务</p>
        </div>
        <a href="https://www.huaweicloud.com/product/obs.html" target="_blank" rel="noreferrer" class="provider-link">
            <i class="fa fa-external-link"></i> 开通地址
        </a>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">AccessKeyId</label>
                    <input type="text" name="obs_ak" value="<?= View::e($conf['obs_ak'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">SecretAccessKey</label>
                    <input type="text" name="obs_sk" value="<?= View::e($conf['obs_sk'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">OBS EndPoint</label>
                    <input type="text" name="obs_endpoint" value="<?= View::e($conf['obs_endpoint'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">OBS桶名称</label>
                    <input type="text" name="obs_bucket" value="<?= View::e($conf['obs_bucket'] ?? '') ?>" class="form-control"/>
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
<div class="provider-card" id="card_upyun">
    <div class="provider-header">
        <div class="provider-icon upyun">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>又拍云</h4>
            <p>又拍云存储服务</p>
        </div>
        <a href="https://console.upyun.com/register/?invite=jUSQy3jyE" target="_blank" rel="noreferrer" class="provider-link">
            <i class="fa fa-external-link"></i> 开通地址
        </a>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">服务名称</label>
                    <input type="text" name="upyun_name" value="<?= View::e($conf['upyun_name'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">操作员名称</label>
                    <input type="text" name="upyun_user" value="<?= View::e($conf['upyun_user'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">操作员密码</label>
                    <input type="text" name="upyun_pwd" value="<?= View::e($conf['upyun_pwd'] ?? '') ?>" class="form-control"/>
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
<div class="provider-card" id="card_qiniu">
    <div class="provider-header">
        <div class="provider-icon qiniu">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>七牛云</h4>
            <p>七牛云对象存储服务</p>
        </div>
        <a href="https://s.qiniu.com/j6zy63" target="_blank" rel="noreferrer" class="provider-link">
            <i class="fa fa-external-link"></i> 开通地址
        </a>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">AccessKey</label>
                    <input type="text" name="qiniu_ak" value="<?= View::e($conf['qiniu_ak'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">SecretKey</label>
                    <input type="text" name="qiniu_sk" value="<?= View::e($conf['qiniu_sk'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">存储空间名称</label>
                    <input type="text" name="qiniu_bucket" value="<?= View::e($conf['qiniu_bucket'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">空间绑定域名</label>
                    <input type="text" name="qiniu_domain" value="<?= View::e($conf['qiniu_domain'] ?? '') ?>" class="form-control"/>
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
<div class="provider-card" id="card_rainyun">
    <div class="provider-header">
        <div class="provider-icon rainyun">
            <i class="fa fa-cloud"></i>
        </div>
        <div class="provider-info">
            <h4>S3 兼容存储</h4>
            <p>连接支持 S3 API 的对象存储服务</p>
        </div>
    </div>
    <div class="provider-body">
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">Access Key ID</label>
                    <input type="text" name="rainyun_ak" value="<?= View::e($conf['rainyun_ak'] ?? '') ?>" class="form-control"/>
                </div>
                <div class="form-group">
                    <label class="form-label">Secret Access Key</label>
                    <input type="text" name="rainyun_sk" value="<?= View::e($conf['rainyun_sk'] ?? '') ?>" class="form-control"/>
                </div>
            </div>
            <div class="form-row two-col">
                <div class="form-group">
                    <label class="form-label">存储空间名称</label>
                    <input type="text" name="rainyun_bucket" value="<?= View::e($conf['rainyun_bucket'] ?? '') ?>" class="form-control" placeholder="Bucket名称"/>
                </div>
                <div class="form-group">
                    <label class="form-label">Endpoint</label>
                    <input type="text" name="rainyun_endpoint" value="<?= View::e($s3Endpoint) ?>" class="form-control" placeholder="如：s3.example.com"/>
                    <span class="help-text">填写服务商提供的 S3 API 端点，支持不带协议的域名</span>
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
