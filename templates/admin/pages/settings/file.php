<?php

declare(strict_types=1);

use RainbowDrive\Support\View;

return static function (array $data): void {
    $conf = is_array($data['conf'] ?? null) ? $data['conf'] : [];
?>
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fa fa-file-o"></i> 文件类型设置</h3>
                </div>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">图片文件类型</label>
                            <input type="text" name="type_image" value="<?= View::e($conf['type_image'] ?? '') ?>" class="form-control" placeholder="jpg|jpeg|png|gif|bmp|webp"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以图片的形式展示，多个类型用 | 分隔</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">音频文件类型</label>
                            <input type="text" name="type_audio" value="<?= View::e($conf['type_audio'] ?? '') ?>" class="form-control" placeholder="mp3|wav|flac|aac|ogg"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以音频的形式展示</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">视频文件类型</label>
                            <input type="text" name="type_video" value="<?= View::e($conf['type_video'] ?? '') ?>" class="form-control" placeholder="mp4|avi|mkv|mov|wmv"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以视频的形式展示</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">禁止上传的文件类型</label>
                            <input type="text" name="type_block" value="<?= View::e($conf['type_block'] ?? '') ?>" class="form-control" placeholder="exe|bat|cmd|sh"/>
                            <span class="help-text">被列入的文件类型将无法上传，多个类型用 | 分隔</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">文件名屏蔽关键词</label>
                            <input type="text" name="name_block" value="<?= View::e($conf['name_block'] ?? '') ?>" class="form-control" placeholder="多个关键词用|隔开"/>
                            <span class="help-text">包含这些关键词的文件名将无法上传</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-header">
                    <h3><i class="fa fa-sliders"></i> 上传限制设置</h3>
                </div>
                <div class="card-body">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">每IP每天限制上传数量</label>
                            <input type="text" name="upload_limit" value="<?= View::e($conf['upload_limit'] ?? '') ?>" class="form-control" placeholder="0或留空为不限制"/>
                            <span class="help-text">限制每个IP每天最多上传的文件数量</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">上传大小限制</label>
                            <div class="input-group">
                                <input type="text" name="upload_size" value="<?= View::e($conf['upload_size'] ?? '') ?>" class="form-control" placeholder="不填写则不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">单个文件的最大上传大小</span>
                        </div>
                    </div>
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">视频文件需要审核</label>
                            <select class="form-control" name="videoreview" default="<?= View::e((string) ($conf['videoreview'] ?? '')) ?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后上传的视频需要管理员审核后才能显示</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">仅限登录用户上传</label>
                            <select class="form-control" name="forcelogin" default="<?= View::e((string) ($conf['forcelogin'] ?? '')) ?>">
                                <option value="0">否</option>
                                <option value="1">是</option>
                            </select>
                            <span class="help-text">开启后只有登录用户才能上传文件</span>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </div>
            </div>
        </form>
<?php
};
