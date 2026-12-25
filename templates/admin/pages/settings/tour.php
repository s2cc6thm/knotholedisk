<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-user-secret"></i> 游客中心公告</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告内容</label>
                            <textarea class="form-control" name="tour_notice" rows="10" placeholder="支持HTML代码，不填写则不显示"><?= View::e($conf['tour_notice'] ?? '') ?></textarea>
                            <span class="help-text">该公告会展示在 /tour/ 游客中心页面，可使用HTML排版。</span>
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
