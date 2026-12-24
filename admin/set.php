<?php

define('IN_ADMIN', true);
include("../includes/common.php");
$csrf_token = csrf_token();
$title='系统设置';
include './head.php';
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");

$mod=isset($_GET['mod'])?$_GET['mod']:'site';


$page_titles = [
    'site' => '网站信息设置',
    'user' => '用户登录设置',
    'security' => '安全验证设置',
    'traffic' => '流量与配额设置',
    'file' => '文件上传设置',
    'green' => '图片检测设置',
    'api' => '系统 API 设置',
    'iptype' => 'IP地址设置',
    'account' => '账号管理设置',
    'announcement' => '用户中心公告管理',
    'tour' => '游客中心公告设置'
];
$current_title = isset($page_titles[$mod]) ? $page_titles[$mod] : '系统设置';
?>
<div class="container">
    
    <div class="page-header-section">
        <div class="page-title">
            <div class="page-title-icon"><i class="fa fa-cog"></i></div>
            <h1><?php echo $current_title; ?></h1>
        </div>
    </div>

    
    <div class="settings-content">
        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
        
        <?php if($mod=='site'): ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-globe"></i> 网站基本信息</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">网站标题</label>
                            <input type="text" name="title" value="<?php echo htmlspecialchars($conf['title']); ?>" class="form-control" required placeholder="请输入网站标题"/>
                            <span class="help-text">显示在浏览器标签页和网站头部的标题</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">网站标题图标（可选）</label>
                            <input type="text" name="site_icon" value="<?php echo htmlspecialchars($conf['site_icon'] ?? ''); ?>" class="form-control" placeholder="留空则不显示，例如 fa-cloud" pattern="fa-[a-z0-9-]+"/>
                            <span class="help-text">填写 Font Awesome 4.7 图标名，例如 fa-cloud；留空则不显示</span>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">管理员 QQ</label>
                            <input type="text" name="admin_qq" value="<?php echo htmlspecialchars($conf['admin_qq'] ?? ''); ?>" class="form-control" placeholder="填写管理员 QQ 号" inputmode="numeric" pattern="[0-9]{5,12}" maxlength="12"/>
                            <span class="help-text">用于消息列表和聊天窗口中显示管理员 QQ 头像，留空则使用默认头像</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">关键字</label>
                            <input type="text" name="keywords" value="<?php echo htmlspecialchars($conf['keywords']); ?>" class="form-control" placeholder="多个关键词用逗号分隔"/>
                            <span class="help-text">用于SEO优化，提高搜索引擎收录</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">网站描述</label>
                            <input type="text" name="description" value="<?php echo htmlspecialchars($conf['description']); ?>" class="form-control" placeholder="简短的网站描述"/>
                            <span class="help-text">显示在搜索引擎结果中的网站简介</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">禁止访问IP</label>
                            <textarea class="form-control" name="blackip" rows="3" placeholder="多个IP用|隔开"><?php echo htmlspecialchars($conf['blackip'])?></textarea>
                            <span class="help-text">被列入黑名单的IP将无法访问网站，多个IP用 | 分隔</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">首页公告</label>
                            <textarea class="form-control" name="gonggao" rows="3" placeholder="支持HTML代码，不填写则不显示"><?php echo htmlspecialchars($conf['gonggao'])?></textarea>
                            <span class="help-text">显示在网站首页顶部的公告内容，支持HTML格式</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">游客中心公告</label>
                            <textarea class="form-control" name="tour_notice" rows="5" placeholder="支持HTML代码，不填写则不显示"><?php echo htmlspecialchars($conf['tour_notice'] ?? '')?></textarea>
                            <span class="help-text">显示在游客中心页面，支持HTML格式</span>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">文件查看页公告</label>
                            <textarea class="form-control" name="gg_file" rows="3" placeholder="支持HTML代码，不填写则不显示"><?php echo htmlspecialchars($conf['gg_file'])?></textarea>
                            <span class="help-text">显示在文件查看页面的公告内容</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">统计代码</label>
                            <textarea class="form-control" name="tongji" rows="3" placeholder="百度统计、Google Analytics等代码"><?php echo htmlspecialchars($conf['tongji'])?></textarea>
                            <span class="help-text">第三方网站统计工具的JS代码，将自动插入到页面底部</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">文件搜索功能</label>
                            <select class="form-control" name="filesearch" default="<?php echo $conf['filesearch']?>">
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

        <?php elseif($mod=='tour'): ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-user-secret"></i> 游客中心公告</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告内容</label>
                            <textarea class="form-control" name="tour_notice" rows="10" placeholder="支持HTML代码，不填写则不显示"><?php echo htmlspecialchars($conf['tour_notice'] ?? '')?></textarea>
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
        <?php elseif($mod=='user'): ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-user"></i> 用户登录配置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">用户登录开关</label>
                            <select class="form-control" name="userlogin" default="<?php echo $conf['userlogin']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后用户可以使用账号密码登录</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">快捷登录开关</label>
                            <select class="form-control" name="quicklogin" id="quicklogin_select" default="<?php echo $conf['quicklogin']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后用户可以使用第三方快捷登录</span>
                        </div>
                    </div>

                    <div id="quicklogin_config" style="<?php echo $conf['quicklogin']==1?'':'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">聚合登录接口地址</label>
                                <input type="text" name="login_apiurl" value="<?php echo htmlspecialchars($conf['login_apiurl']); ?>" class="form-control" placeholder="https://example.com/"/>
                                <span class="help-text">接口地址要以http://或https://开头，以/结尾</span>
                            </div>
                        </div>

                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">应用APPID</label>
                                <input type="text" name="login_appid" value="<?php echo htmlspecialchars($conf['login_appid']); ?>" class="form-control" placeholder="从登录接口获取"/>
                            </div>
                            <div class="form-group">
                                <label class="form-label">应用APPKEY</label>
                                <input type="text" name="login_appkey" value="<?php echo htmlspecialchars($conf['login_appkey']); ?>" class="form-control" placeholder="从登录接口获取"/>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">开启的登录方式</label>
                                <div class="checkbox-group">
                                    <input type="hidden" name="login_qq" value="0"/>
                                    <input type="hidden" name="login_wx" value="0"/>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="login_qq" value="1" <?php echo $conf['login_qq']?'checked':null;?>>
                                        <span class="checkmark"><i class="fa fa-qq"></i> QQ登录</span>
                                    </label>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="login_wx" value="1" <?php echo $conf['login_wx']?'checked':null;?>>
                                        <span class="checkmark"><i class="fa fa-weixin"></i> 微信登录</span>
                                    </label>
                                </div>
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
            <div class="card-footer info-footer">
                <i class="fa fa-info-circle"></i>
                <span>请勿随意更换快捷登录接口，以免导致用户无法登录。<br>推荐登录接口，注册就送无限QQ额度，<a href="https://log.knight.vin" target="_blank" rel="noreferrer">点击进入</a></span>
            </div>
        </div>

        <?php elseif($mod=='traffic'): ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-hdd-o"></i> 用户存储配额设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">用户默认存储配额</label>
                            <div class="input-group">
                                <input type="text" name="user_storage_quota" value="<?php echo htmlspecialchars($conf['user_storage_quota']); ?>" class="form-control" placeholder="0为不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">每个用户默认可使用的存储空间大小</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">用户默认流量配额</label>
                            <div class="input-group">
                                <input type="text" name="user_traffic_quota" value="<?php echo htmlspecialchars($conf['user_traffic_quota']); ?>" class="form-control" placeholder="0为不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">流量是指用户上传的文件被浏览、下载所消耗的流量</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">默认流量配额自动重置周期</label>
                            <div class="input-group">
                                <input type="text" name="traffic_quota_reset_interval" value="<?php echo htmlspecialchars($conf['traffic_quota_reset_interval']); ?>" class="form-control" placeholder="默认30天"/>
                                <span class="input-addon">天</span>
                            </div>
                            <span class="help-text">0为不自动重置，设置为N天则每N天自动重置一次用户流量配额</span>
                        </div>
                    </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-user-secret"></i> 游客 IP 封禁设置</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">游客封禁时长</label>
                        <div class="input-group">
                            <input type="text" name="guest_ban_duration" value="<?php echo htmlspecialchars($conf['guest_ban_duration'] ?? '86400'); ?>" class="form-control" placeholder="默认86400"/>
                            <span class="input-addon">秒</span>
                        </div>
                        <span class="help-text">游客被封禁的时间长度（86400秒=24小时）</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-bar-chart"></i> 流量日志与监控</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">启用流量日志记录</label>
                            <select class="form-control" name="traffic_log_enabled" default="<?php echo $conf['traffic_log_enabled']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后将记录详细的流量使用日志</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">启用流量使用预警</label>
                            <select class="form-control" name="traffic_alert_enabled" default="<?php echo $conf['traffic_alert_enabled']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">当用户流量使用超过阈值时发送预警</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">流量使用预警阈值</label>
                            <div class="input-group">
                                <input type="text" name="traffic_alert_threshold" value="<?php echo htmlspecialchars($conf['traffic_alert_threshold']); ?>" class="form-control" placeholder="默认80"/>
                                <span class="input-addon">%</span>
                            </div>
                            <span class="help-text">当流量使用达到配额的此百分比时触发预警</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">启用异常流量检测</label>
                            <select class="form-control" name="traffic_anomaly_detection" default="<?php echo $conf['traffic_anomaly_detection']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">自动检测异常的流量使用模式</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">异常流量检测时间窗口</label>
                            <div class="input-group">
                                <input type="text" name="traffic_anomaly_window" value="<?php echo htmlspecialchars($conf['traffic_anomaly_window'] ?? '60'); ?>" class="form-control" placeholder="默认60"/>
                                <span class="input-addon">分钟</span>
                            </div>
                            <span class="help-text">检测异常流量的时间窗口（默认60分钟）</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">异常访问次数阈值</label>
                            <div class="input-group">
                                <input type="text" name="traffic_anomaly_count" value="<?php echo htmlspecialchars($conf['traffic_anomaly_count'] ?? '50'); ?>" class="form-control" placeholder="默认50"/>
                                <span class="input-addon">次</span>
                            </div>
                            <span class="help-text">在时间窗口内访问超过此次数视为异常（0为不限制）</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">异常平均流量阈值</label>
                            <div class="input-group">
                                <input type="text" name="traffic_anomaly_avg_size" value="<?php echo htmlspecialchars($conf['traffic_anomaly_avg_size'] ?? '100'); ?>" class="form-control" placeholder="默认100"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">平均单次访问流量超过此值视为异常（0为不限制）</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">登录用户异常封禁</label>
                            <select class="form-control" name="user_anomaly_ban_enabled" default="<?php echo $conf['user_anomaly_ban_enabled'] ?? '0'?>">
                                <option value="0">关闭（仅记录日志）</option>
                                <option value="1">开启（封禁账号）</option>
                            </select>
                            <span class="help-text">登录用户恶意刷流量时是否封禁账号</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">用户异常封禁时长</label>
                            <div class="input-group">
                                <input type="text" name="user_anomaly_ban_duration" value="<?php echo htmlspecialchars($conf['user_anomaly_ban_duration'] ?? '86400'); ?>" class="form-control" placeholder="默认86400"/>
                                <span class="input-addon">秒</span>
                            </div>
                            <span class="help-text">用户被封禁的时间长度（86400秒=24小时）</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">重置状态查看</label>
                            <div class="btn-group-inline">
                                <button type="button" class="btn btn-info" onclick="checkResetStatus()">
                                    <i class="fa fa-search"></i> 检查用户重置状态
                                </button>
                                <button type="button" class="btn btn-warning" onclick="fixResetIssues()">
                                    <i class="fa fa-wrench"></i> 修复重置问题
                                </button>
                            </div>
                            <div id="reset-status-info" class="status-info-box" style="display:none;"></div>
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

        <?php elseif($mod=='file'): ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-file-o"></i> 文件类型设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">图片文件类型</label>
                            <input type="text" name="type_image" value="<?php echo htmlspecialchars($conf['type_image']); ?>" class="form-control" placeholder="jpg|jpeg|png|gif|bmp|webp"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以图片的形式展示，多个类型用 | 分隔</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">音频文件类型</label>
                            <input type="text" name="type_audio" value="<?php echo htmlspecialchars($conf['type_audio']); ?>" class="form-control" placeholder="mp3|wav|flac|aac|ogg"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以音频的形式展示</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">视频文件类型</label>
                            <input type="text" name="type_video" value="<?php echo htmlspecialchars($conf['type_video']); ?>" class="form-control" placeholder="mp4|avi|mkv|mov|wmv"/>
                            <span class="help-text">在文件预览页面，以上文件类型将以视频的形式展示</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">禁止上传的文件类型</label>
                            <input type="text" name="type_block" value="<?php echo htmlspecialchars($conf['type_block']); ?>" class="form-control" placeholder="exe|bat|cmd|sh"/>
                            <span class="help-text">被列入的文件类型将无法上传，多个类型用 | 分隔</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">文件名屏蔽关键词</label>
                            <input type="text" name="name_block" value="<?php echo htmlspecialchars($conf['name_block']); ?>" class="form-control" placeholder="多个关键词用|隔开"/>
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
                            <input type="text" name="upload_limit" value="<?php echo htmlspecialchars($conf['upload_limit']); ?>" class="form-control" placeholder="0或留空为不限制"/>
                            <span class="help-text">限制每个IP每天最多上传的文件数量</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">上传大小限制</label>
                            <div class="input-group">
                                <input type="text" name="upload_size" value="<?php echo htmlspecialchars($conf['upload_size']); ?>" class="form-control" placeholder="不填写则不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">单个文件的最大上传大小</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">视频文件需要审核</label>
                            <select class="form-control" name="videoreview" default="<?php echo $conf['videoreview']?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后上传的视频需要管理员审核后才能显示</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">仅限登录用户上传</label>
                            <select class="form-control" name="forcelogin" default="<?php echo $conf['forcelogin']?>">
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
                </form>
            </div>
        </div>

        <?php elseif($mod=='green'): 
            $green_label_porn = explode(',', $conf['green_label_porn']);
            $green_label_terrorism = explode(',', $conf['green_label_terrorism']);
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-shield"></i> 内容安全检测配置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">图片违规检测</label>
                            <select class="form-control" name="green_check" id="green_check" default="<?php echo $conf['green_check']?>">
                                <option value="0">关闭</option>
                                <option value="1">阿里云内容安全接口</option>
                                <option value="2">腾讯云内容安全接口</option>
                            </select>
                            <span class="help-text">选择内容安全检测服务提供商</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">图片检测访问网址</label>
                            <input type="text" name="apiurl" value="<?php echo htmlspecialchars($conf['apiurl']); ?>" class="form-control" placeholder="不填写则默认使用当前网址"/>
                            <span class="help-text">图片检测时云服务商访问本站的网址，不填写则默认使用当前网址</span>
                        </div>
                    </div>

                    
                    <div id="green_aliyun" class="provider-config" style="<?php echo $conf['green_check']!='1'?'display:none;':''; ?>">
                        <div class="config-section">
                            <h4><i class="fa fa-cloud"></i> 阿里云配置</h4>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">阿里云AccessKey Id</label>
                                    <input type="text" name="aliyun_ak" value="<?php echo htmlspecialchars($conf['aliyun_ak']); ?>" class="form-control"/>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">阿里云AccessKey Secret</label>
                                    <input type="text" name="aliyun_sk" value="<?php echo htmlspecialchars($conf['aliyun_sk']); ?>" class="form-control"/>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">图片检测接入区域</label>
                                    <select class="form-control" name="green_check_region" default="<?php echo $conf['green_check_region']?>">
                                        <option value="cn-beijing">华北2（北京）</option>
                                        <option value="cn-shanghai">华东2（上海）</option>
                                        <option value="cn-shenzhen">华南1（深圳）</option>
                                        <option value="ap-southeast-1">新加坡</option>
                                        <option value="us-west-1">美西</option>
                                    </select>
                                    <span class="help-text">选择一个离本站服务器最近的区域以提升检测速度</span>
                                </div>
                            </div>

                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">图片智能鉴黄</label>
                                    <select class="form-control" name="green_check_porn" id="green_check_porn" default="<?php echo $conf['green_check_porn']?>">
                                        <option value="0">关闭</option>
                                        <option value="1">开启</option>
                                    </select>
                                </div>
                            </div>

                            <div id="green_check_porn_" class="checkbox-config" style="<?php echo $conf['green_check_porn']!=1?'display:none;':''; ?>">
                                <label class="form-label">图片智能鉴黄屏蔽类型</label>
                                <div class="checkbox-group">
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="green_label_porn[]" value="porn" <?php echo in_array('porn',$green_label_porn)?'checked':null;?>>
                                        <span class="checkmark">色情图片（porn）</span>
                                    </label>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="green_label_porn[]" value="sexy" <?php echo in_array('sexy',$green_label_porn)?'checked':null;?>>
                                        <span class="checkmark">性感图片（sexy）</span>
                                    </label>
                                </div>
                            </div>

                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">图片暴恐涉政识别</label>
                                    <select class="form-control" name="green_check_terrorism" id="green_check_terrorism" default="<?php echo $conf['green_check_terrorism']?>">
                                        <option value="0">关闭</option>
                                        <option value="1">开启</option>
                                    </select>
                                </div>
                            </div>

                            <div id="green_check_terrorism_" class="checkbox-config" style="<?php echo $conf['green_check_terrorism']!=1?'display:none;':''; ?>">
                                <label class="form-label">图片暴恐涉政识别屏蔽类型</label>
                                <div class="checkbox-group">
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="bloody" <?php echo in_array('bloody',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">血腥（bloody）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="explosion" <?php echo in_array('explosion',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">爆炸烟光（explosion）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="outfit" <?php echo in_array('outfit',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">特殊装束（outfit）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="logo" <?php echo in_array('logo',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">特殊标识（logo）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="weapon" <?php echo in_array('weapon',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">武器（weapon）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="politics" <?php echo in_array('politics',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">涉政（politics）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="violence" <?php echo in_array('violence',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">打斗（violence）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="crowd" <?php echo in_array('crowd',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">聚众（crowd）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="parade" <?php echo in_array('parade',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">游行（parade）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="carcrash" <?php echo in_array('carcrash',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">车祸现场（carcrash）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="flag" <?php echo in_array('flag',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">旗帜（flag）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="location" <?php echo in_array('location',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">地标（location）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="drug" <?php echo in_array('drug',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">涉毒（drug）</span></label>
                                    <label class="checkbox-item"><input type="checkbox" name="green_label_terrorism[]" value="gamble" <?php echo in_array('gamble',$green_label_terrorism)?'checked':null;?>> <span class="checkmark">赌博（gamble）</span></label>
                                </div>
                            </div>
                        </div>
                    </div>

                    
                    <div id="green_qcloud" class="provider-config" style="<?php echo $conf['green_check']!='2'?'display:none;':''; ?>">
                        <div class="config-section">
                            <h4><i class="fa fa-cloud"></i> 腾讯云配置</h4>
                            <div class="form-row two-col">
                                <div class="form-group">
                                    <label class="form-label">腾讯云SecretId</label>
                                    <input type="text" name="qcloud_green_id" value="<?php echo htmlspecialchars($conf['qcloud_green_id']); ?>" class="form-control"/>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">腾讯云SecretKey</label>
                                    <input type="text" name="qcloud_green_key" value="<?php echo htmlspecialchars($conf['qcloud_green_key']); ?>" class="form-control"/>
                                </div>
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">图片检测接入区域</label>
                                    <select class="form-control" name="green_check_region" default="<?php echo $conf['green_check_region']?>">
                                        <option value="ap-beijing">华北地区(北京)</option>
                                        <option value="ap-shanghai">华东地区(上海)</option>
                                        <option value="ap-guangzhou">华南地区(广州)</option>
                                        <option value="ap-mumbai">亚太南部(孟买)</option>
                                        <option value="ap-singapore">亚太东南(新加坡)</option>
                                        <option value="eu-frankfurt">欧洲地区(法兰克福)</option>
                                        <option value="na-ashburn">美国东部(弗吉尼亚)</option>
                                        <option value="na-siliconvalley">美国西部(硅谷)</option>
                                    </select>
                                    <span class="help-text">选择一个离本站服务器最近的区域以提升检测速度</span>
                                </div>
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
            <div class="card-footer info-footer">
                <i class="fa fa-info-circle"></i>
                <span>
                    阿里云内容安全接口：<a href="https://yundun.console.aliyun.com/?p=cts#/api/statistics" target="_blank" rel="noreferrer">点此进入</a> | 
                    <a href="https://usercenter.console.aliyun.com/#/manage/ak" target="_blank" rel="noreferrer">获取密钥</a> &nbsp;&nbsp;
                    腾讯云内容安全接口：<a href="https://cloud.tencent.com/product/ims" target="_blank" rel="noreferrer">点此进入</a> | 
                    <a href="https://console.cloud.tencent.com/cam/capi" target="_blank" rel="noreferrer">获取密钥</a>
                </span>
            </div>
        </div>

        <?php elseif($mod=='api'):
            $apiManifest = require SYSTEM_ROOT . 'api_manifest.php';
            $apiModuleEnabled = function ($code) use ($conf) {
                $key = 'api_module_' . $code;
                return !array_key_exists($key, $conf) || trim((string)$conf[$key]) === '' || (string)$conf[$key] === '1';
            };
            $apiScriptPath = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
            $apiAdminPath = rtrim(dirname($apiScriptPath), '/');
            $apiRootPath = rtrim(dirname($apiAdminPath), '/');
            $apiRootUrl = (is_https() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . ($apiRootPath === '' || $apiRootPath === '/' ? '' : $apiRootPath) . '/';
        ?>

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-code"></i> 系统 API 设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">系统 API 总开关</label>
                            <select class="form-control" name="api_open" default="<?php echo htmlspecialchars((string)($conf['api_open'] ?? '0')); ?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">关闭后所有 API 请求统一返回错误码 -5，不影响网站网页功能；开启后还需模块开关放行对应模块。</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">浏览器来源域名白名单</label>
                            <input type="text" name="api_referer" value="<?php echo htmlspecialchars($conf['api_referer'] ?? ''); ?>" class="form-control" placeholder="example.com|example.org"/>
                            <span class="help-text">多个域名用 | 隔开，留空不限制。仅校验浏览器携带的 Origin/Referer，App 与服务端调用不受影响；同时作为跨域允许来源。</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">开放模块</label>
                            <div class="checkbox-group">
                                <?php foreach ($apiManifest['modules'] as $moduleCode => $moduleMeta): ?>
                                    <input type="hidden" name="api_module_<?php echo htmlspecialchars($moduleCode); ?>" value="0"/>
                                    <label class="checkbox-item">
                                        <input type="checkbox" name="api_module_<?php echo htmlspecialchars($moduleCode); ?>" value="1" <?php echo $apiModuleEnabled($moduleCode) ? 'checked' : ''; ?>>
                                        <span class="checkmark"><strong><?php echo htmlspecialchars($moduleMeta['title']); ?></strong> — <?php echo htmlspecialchars($moduleMeta['desc']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <span class="help-text">关闭某模块后，该模块下的全部接口返回错误码 -5。登录、注册接口属于“账号与认证”模块。</span>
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

        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-book"></i> API 接入信息与文档</h3>
            </div>
            <div class="card-body">
                <div class="api-redirect-notice">
                    <div class="redirect-content">
                        <h4>统一 API 入口</h4>
                        <p>基础地址：<code><?php echo htmlspecialchars($apiRootUrl . 'api.php'); ?></code></p>
                        <p>认证方式：除登录、注册、发送注册邮箱验证码外，所有接口需在请求头携带 <code>Authorization: Bearer &lt;token&gt;</code>，Token 有效期为 30 天。</p>
                        <p>请求参数可使用 Query、表单、JSON 或 multipart/form-data；响应统一为 <code>{"code":0,"msg":"ok","data":{...}}</code>。</p>
                        <div class="redirect-link-box">
                            <a href="<?php echo htmlspecialchars($apiRootUrl . 'doc.php'); ?>" class="btn btn-primary redirect-btn" target="_blank" rel="noreferrer">
                                <i class="fa fa-external-link"></i> 打开系统 API 文档
                            </a>
                            <p class="redirect-hint">
                                <i class="fa fa-info-circle"></i>
                                接口文档与后台共用同一份接口清单，文档包含全部接口的参数、返回字段、错误码和支付处理说明。
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <?php elseif($mod=='iptype'): ?>
        
        <section class="ip-settings-page">
            <div class="ip-settings-intro">
                <div class="ip-settings-intro-icon"><i class="fa fa-map-marker"></i></div>
                <div class="ip-settings-intro-copy"><h2>访客 IP 来源</h2><p>选择系统记录访客地址时使用的来源。检测结果仅反映当前访问请求。</p></div>
                <button type="button" class="ip-refresh-button" id="ip-refresh-button"><i class="fa fa-refresh"></i> 重新检测</button>
            </div>
            <form onsubmit="return saveSetting(this)" method="post" class="ip-settings-form">
                <div class="ip-detection-status" id="ip-detection-status" role="status" aria-live="polite"><i class="fa fa-circle-o-notch fa-spin"></i> 正在检测请求地址…</div>
                <div class="ip-source-list" role="radiogroup" aria-label="选择访客 IP 来源">
                    <?php
                    $ipSources = [
                        0 => ['label' => 'X-Forwarded-For', 'description' => '常见代理链路头。只有可信代理会覆盖此值时才适合使用。'],
                        1 => ['label' => 'X-Real-IP', 'description' => '常用于 CDN 或反向代理。请确认代理会覆盖客户端传入的同名请求头。'],
                        2 => ['label' => 'Remote Address', 'description' => 'Web 服务器直接看到的连接地址；经过 CDN 时通常显示 CDN 节点地址。']
                    ];
                    $selectedIpType = isset($conf['ip_type']) ? (int) $conf['ip_type'] : 2;
                    foreach ($ipSources as $ipSourceValue => $ipSource):
                    ?>
                    <label class="ip-source-option<?php echo $selectedIpType === $ipSourceValue ? ' is-selected' : ''; ?>">
                        <input type="radio" name="ip_type" value="<?php echo $ipSourceValue; ?>" <?php echo $selectedIpType === $ipSourceValue ? 'checked' : ''; ?>>
                        <span class="ip-source-check"><i class="fa fa-check"></i></span>
                        <span class="ip-source-main"><span class="ip-source-name"><?php echo htmlspecialchars($ipSource['label']); ?></span><span class="ip-source-description"><?php echo htmlspecialchars($ipSource['description']); ?></span></span>
                        <span class="ip-source-result"><span class="ip-source-ip" data-ip-source="<?php echo $ipSourceValue; ?>">等待检测</span><span class="ip-source-city" data-city-source="<?php echo $ipSourceValue; ?>"></span></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="ip-settings-note"><i class="fa fa-info-circle"></i><span>转发请求头可能被伪造。使用 CDN 或反向代理时，请确保服务器只信任已配置的代理。</span></div>
                <div class="ip-settings-actions"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> 保存设置</button></div>
            </form>
        </section>
        <script>
        function loadIpSourceData(){
            var status = $('#ip-detection-status');
            status.removeClass('is-error is-success').html('<i class="fa fa-circle-o-notch fa-spin"></i> 正在检测请求地址…');
            $('#ip-refresh-button').prop('disabled', true);
            $.ajax({type:'GET',url:'ajax.php?act=iptype',dataType:'json'}).done(function(data){
                if(!Array.isArray(data) || data.length !== 3){
                    status.addClass('is-error').text('检测结果格式异常，请稍后重试。');
                    return;
                }
                $.each(data,function(k,item){
                    $('[data-ip-source="'+k+'"]').text(item.ip || '未获取到地址');
                    $('[data-city-source="'+k+'"]').text(item.city || '');
                });
                status.addClass('is-success').html('<i class="fa fa-check-circle"></i> 检测完成');
            }).fail(function(){
                status.addClass('is-error').text('检测失败，请检查网络后重试。');
                $('[data-ip-source]').text('检测失败');
            }).always(function(){
                $('#ip-refresh-button').prop('disabled', false);
            });
        }
        $(document).ready(function(){
            $('input[name="ip_type"]').on('change',function(){
                $('.ip-source-option').removeClass('is-selected');
                $(this).closest('.ip-source-option').addClass('is-selected');
            });
            $('#ip-refresh-button').on('click',loadIpSourceData);
            loadIpSourceData();
        });
        </script>

        <?php elseif($mod=='announcement'):
            
            $action = isset($_GET['action']) ? $_GET['action'] : 'list';
            
            if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['do'])){
                if(!checkRefererHost())exit;
                $do = $_POST['do'];
                
                if($do == 'add' || $do == 'edit'){
                    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
                    $title = trim($_POST['title']);
                    $content = $_POST['content'];
                    $type = intval($_POST['type']);
                    $status = intval($_POST['status']);
                    $sort = intval($_POST['sort']);
                    $start_time = !empty($_POST['start_time']) ? $_POST['start_time'] : null;
                    $end_time = !empty($_POST['end_time']) ? $_POST['end_time'] : null;
                    
                    if(empty($title)){
                        showmsg('公告标题不能为空！', 3);
                    }
                    
                    $data = [
                        ':title' => $title,
                        ':content' => $content,
                        ':type' => $type,
                        ':status' => $status,
                        ':sort' => $sort,
                        ':start_time' => $start_time,
                        ':end_time' => $end_time
                    ];
                    
                    if($do == 'add'){
                        $sql = "INSERT INTO pre_user_announcement (title, content, type, status, sort, start_time, end_time, create_time, update_time) VALUES (:title, :content, :type, :status, :sort, :start_time, :end_time, NOW(), NOW())";
                        $result = $DB->exec($sql, $data);
                        if($result){
                            showmsg('添加公告成功！', 1);
                        }else{
                            showmsg('添加失败：'.$DB->error(), 3);
                        }
                    }else{
                        $data[':id'] = $id;
                        $sql = "UPDATE pre_user_announcement SET title=:title, content=:content, type=:type, status=:status, sort=:sort, start_time=:start_time, end_time=:end_time, update_time=NOW() WHERE id=:id";
                        $result = $DB->exec($sql, $data);
                        if($result !== false){
                            showmsg('修改公告成功！', 1);
                        }else{
                            showmsg('修改失败：'.$DB->error(), 3);
                        }
                    }
                }elseif($do == 'delete'){
                    $id = intval($_POST['id']);
                    $result = $DB->exec("DELETE FROM pre_user_announcement WHERE id=:id", [':id'=>$id]);
                    if($result){
                        exit(json_encode(['code'=>0, 'msg'=>'删除成功']));
                    }else{
                        exit(json_encode(['code'=>-1, 'msg'=>'删除失败']));
                    }
                }elseif($do == 'toggle'){
                    $id = intval($_POST['id']);
                    $status = intval($_POST['status']);
                    $result = $DB->exec("UPDATE pre_user_announcement SET status=:status, update_time=NOW() WHERE id=:id", [':status'=>$status, ':id'=>$id]);
                    if($result !== false){
                        exit(json_encode(['code'=>0, 'msg'=>'操作成功']));
                    }else{
                        exit(json_encode(['code'=>-1, 'msg'=>'操作失败']));
                    }
                }
            }
            
            
            $announcements = $DB->getAll("SELECT * FROM pre_user_announcement ORDER BY sort DESC, id DESC");
            
            
            $edit_item = null;
            if($action == 'edit' && isset($_GET['id'])){
                $edit_id = intval($_GET['id']);
                $edit_item = $DB->getRow("SELECT * FROM pre_user_announcement WHERE id=:id", [':id'=>$edit_id]);
            }
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-bullhorn"></i> 公告列表</h3>
                <a href="./set.php?mod=announcement&action=add" class="btn btn-primary btn-sm">
                    <i class="fa fa-plus"></i> 添加公告
                </a>
            </div>
            <div class="card-body">
                <?php if($action == 'list'): ?>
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
                            <?php foreach($announcements as $item): ?>
                            <tr>
                                <td data-label="ID"><?php echo $item['id']; ?></td>
                                <td data-label="排序"><?php echo $item['sort']; ?></td>
                                <td data-label="标题"><span class="announcement-title"><?php echo htmlspecialchars($item['title']); ?></span></td>
                                <td data-label="类型">
                                    <?php if($item['type']==1): ?>
                                    <span class="badge badge-info">普通</span>
                                    <?php elseif($item['type']==2): ?>
                                    <span class="badge badge-warning">重要</span>
                                    <?php else: ?>
                                    <span class="badge badge-danger">紧急</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="状态">
                                    <?php if($item['status']==1): ?>
                                    <span class="badge badge-success">启用</span>
                                    <?php else: ?>
                                    <span class="badge badge-default">禁用</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="创建时间"><?php echo $item['create_time']; ?></td>
                                <td class="col-ann-actions" data-label="操作">
                                    <a href="./set.php?mod=announcement&action=edit&id=<?php echo $item['id']; ?>" class="btn btn-xs btn-info"><i class="fa fa-edit"></i> 编辑</a>
                                    <button type="button" class="btn btn-xs <?php echo $item['status']==1?'btn-warning':'btn-success'; ?>" onclick="toggleAnnouncement(<?php echo $item['id']; ?>, <?php echo $item['status']==1?0:1; ?>)"><i class="fa fa-<?php echo $item['status']==1?'pause':'play'; ?>"></i> <?php echo $item['status']==1?'禁用':'启用'; ?></button>
                                    <button type="button" class="btn btn-xs btn-danger" onclick="deleteAnnouncement(<?php echo $item['id']; ?>)"><i class="fa fa-trash"></i> 删除</button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($announcements)): ?>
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
                <form action="./set.php?mod=announcement" method="post" class="settings-form">
                    <input type="hidden" name="do" value="<?php echo $action; ?>"/>
                    <?php if($edit_item): ?>
                    <input type="hidden" name="id" value="<?php echo $edit_item['id']; ?>"/>
                    <?php endif; ?>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告标题 <span class="required">*</span></label>
                            <input type="text" name="title" value="<?php echo $edit_item ? htmlspecialchars($edit_item['title']) : ''; ?>" class="form-control" required placeholder="请输入公告标题"/>
                        </div>
                    </div>
                    
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">公告类型</label>
                            <select class="form-control" name="type">
                                <option value="1" <?php echo ($edit_item && $edit_item['type']==1)?'selected':''; ?>>普通公告</option>
                                <option value="2" <?php echo ($edit_item && $edit_item['type']==2)?'selected':''; ?>>重要公告</option>
                                <option value="3" <?php echo ($edit_item && $edit_item['type']==3)?'selected':''; ?>>紧急公告</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">排序权重</label>
                            <input type="number" name="sort" value="<?php echo $edit_item ? intval($edit_item['sort']) : '0'; ?>" class="form-control" placeholder="数值越大越靠前"/>
                            <span class="help-text">数值越大，公告显示越靠前</span>
                        </div>
                    </div>
                    
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">开始时间</label>
                            <input type="datetime-local" name="start_time" value="<?php echo $edit_item && $edit_item['start_time'] ? date('Y-m-d\TH:i', strtotime($edit_item['start_time'])) : ''; ?>" class="form-control"/>
                            <span class="help-text">留空表示立即显示</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">结束时间</label>
                            <input type="datetime-local" name="end_time" value="<?php echo $edit_item && $edit_item['end_time'] ? date('Y-m-d\TH:i', strtotime($edit_item['end_time'])) : ''; ?>" class="form-control"/>
                            <span class="help-text">留空表示永不过期</span>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">公告内容（支持HTML）</label>
                            <textarea class="form-control" name="content" rows="8" placeholder="支持HTML代码"><?php echo $edit_item ? htmlspecialchars($edit_item['content']) : ''; ?></textarea>
                            <span class="help-text">支持HTML标签，可用于添加链接、样式等</span>
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">状态</label>
                            <select class="form-control" name="status">
                                <option value="1" <?php echo (!$edit_item || $edit_item['status']==1)?'selected':''; ?>>启用</option>
                                <option value="0" <?php echo ($edit_item && $edit_item['status']==0)?'selected':''; ?>>禁用</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> <?php echo $action=='add'?'添加公告':'保存修改'; ?>
                        </button>
                        <a href="./set.php?mod=announcement" class="btn btn-default">
                            <i class="fa fa-arrow-left"></i> 返回列表
                        </a>
                    </div>
                </form>
                <?php endif; ?>
            </div>
        </div>
        
        <style>
        .announcement-list {
            width: 100%;
        }
        .announcement-list .table-responsive-wrapper {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }
        .announcement-list .data-table {
            width: 100%;
            min-width: 700px;
            border-collapse: collapse;
        }
        .announcement-list .data-table th,
        .announcement-list .data-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        .announcement-list .data-table th {
            background: #f8fafc;
            font-weight: 600;
            color: #475569;
        }
        .announcement-list .data-table tr:hover {
            background: #f8fafc;
        }
        .announcement-list .col-ann-actions {
            white-space: nowrap;
        }
        .announcement-list .col-ann-actions .btn {
            margin: 2px 4px 2px 0;
        }
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.5;
        }
        .badge-info { background: #e0f2fe; color: #0369a1; }
        .badge-warning { background: #fef3c7; color: #92400e; }
        .badge-danger { background: #fee2e2; color: #991b1b; }
        .badge-success { background: #dcfce7; color: #166534; }
        .badge-default { background: #f1f5f9; color: #64748b; }
        .required { color: #ef4444; }
        .text-center { text-align: center; }
        @media (max-width: 1199px) {
            .announcement-list .table-responsive-wrapper {
                overflow-x: visible;
            }
            .announcement-list .data-table {
                display: block;
                min-width: 0;
                border-collapse: separate;
            }
            .announcement-list .data-table thead {
                display: none;
            }
            .announcement-list .data-table tbody {
                display: block;
            }
            .announcement-list .data-table tbody tr {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 6px 10px;
                padding: 12px 0;
                border: 0;
                border-bottom: 1px solid #e2e8f0;
                background: transparent;
            }
            .announcement-list .data-table tbody tr:last-child {
                border-bottom: 0;
            }
            .announcement-list .data-table tbody tr:hover {
                background: transparent;
            }
            .announcement-list .data-table tbody tr.empty-row {
                display: block;
                padding: 0;
                border-bottom: 0;
            }
            .announcement-list .data-table tbody td {
                display: block;
                width: auto;
                padding: 0;
                border: 0;
                text-align: left;
                overflow-wrap: anywhere;
                word-break: break-word;
            }
            .announcement-list .data-table tbody td[data-label="标题"] {
                order: 1;
                flex: 1 1 100%;
                min-width: 0;
                font-size: 14px;
                font-weight: 600;
                line-height: 1.55;
                color: #1e293b;
            }
            .announcement-list .announcement-title {
                display: block;
            }
            .announcement-list .data-table tbody td[data-label="类型"] {
                order: 2;
                line-height: 1;
            }
            .announcement-list .data-table tbody td[data-label="状态"] {
                order: 3;
                line-height: 1;
            }
            .announcement-list .data-table tbody td[data-label="创建时间"] {
                order: 4;
                font-size: 12px;
                color: #64748b;
                white-space: nowrap;
            }
            .announcement-list .data-table tbody td[data-label="ID"],
            .announcement-list .data-table tbody td[data-label="排序"] {
                order: 5;
                font-size: 11px;
                font-weight: 500;
                color: #94a3b8;
                white-space: nowrap;
            }
            .announcement-list .data-table tbody td[data-label="ID"]::before {
                content: "ID ";
            }
            .announcement-list .data-table tbody td[data-label="排序"]::before {
                content: "排序 ";
            }
            .announcement-list .data-table tbody td.col-ann-actions {
                order: 6;
                flex: 1 1 100%;
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 8px;
                margin-top: 2px;
                white-space: normal;
            }
            .announcement-list .col-ann-actions .btn {
                width: auto;
                margin: 0;
                flex: 1 1 0;
                min-width: 72px;
                height: 30px;
                padding: 0 10px;
                font-size: 12px;
                justify-content: center;
            }
            .announcement-list .data-table tbody tr.empty-row td {
                display: block;
                padding: 0;
                text-align: center;
            }
        }
        </style>
        
        <script>
        function deleteAnnouncement(id){
            if(confirm('确定要删除这条公告吗？')){
                $.ajax({
                    type: 'POST',
                    url: './set.php?mod=announcement',
                    data: {do: 'delete', id: id},
                    dataType: 'json',
                    success: function(data){
                        if(data.code == 0){
                            alert('删除成功');
                            location.reload();
                        }else{
                            alert(data.msg);
                        }
                    }
                });
            }
        }
        function toggleAnnouncement(id, status){
            var msg = status == 1 ? '启用' : '禁用';
            if(confirm('确定要'+msg+'这条公告吗？')){
                $.ajax({
                    type: 'POST',
                    url: './set.php?mod=announcement',
                    data: {do: 'toggle', id: id, status: status},
                    dataType: 'json',
                    success: function(data){
                        if(data.code == 0){
                            alert('操作成功');
                            location.reload();
                        }else{
                            alert(data.msg);
                        }
                    }
                });
            }
        }
        </script>

        <?php elseif($mod=='security'):
            $verifyProviderValue = \lib\HumanVerify::provider();
            $messageRateLimitValue = (isset($conf['message_rate_limit']) && $conf['message_rate_limit'] !== '') ? intval($conf['message_rate_limit']) : 3;
        ?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-shield"></i> 人机验证设置</h3>
            </div>
            <div class="card-body">
                <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">验证平台</label>
                            <select class="form-control" name="verify_provider" default="<?php echo htmlspecialchars($verifyProviderValue); ?>">
                                <option value="off">关闭</option>
                                <option value="dingxiang">顶象验证码</option>
                                <option value="geetest">极验 GeeTest v4</option>
                                <option value="turnstile">Cloudflare Turnstile</option>
                            </select>
                            <span class="help-text">启用后将在用户登录、注册获取邮箱验证码、管理员登录及消息发送触发频率限制时进行人机验证</span>
                        </div>
                    </div>

                    <div data-verify-provider="dingxiang" style="<?php echo $verifyProviderValue === 'dingxiang' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">顶象 App ID</label>
                                <input type="text" name="dingxiang_app_id" value="<?php echo htmlspecialchars($conf['dingxiang_app_id'] ?? ''); ?>" class="form-control" placeholder="请输入顶象 App ID" autocomplete="off" maxlength="128"/>
                                <span class="help-text">顶象控制台「无感验证 - 应用管理」中的 AppId</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">顶象 App Secret</label>
                                <input type="password" name="dingxiang_app_secret" value="<?php echo htmlspecialchars($conf['dingxiang_app_secret'] ?? ''); ?>" class="form-control" placeholder="请输入顶象 App Secret" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">仅保存在服务端，用于 tokenVerify 校验签名</span>
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label class="form-label">顶象 API Server</label>
                                <input type="url" name="dingxiang_api_server" value="<?php echo htmlspecialchars($conf['dingxiang_api_server'] ?? ''); ?>" class="form-control" placeholder="https://cap.dingxiang-inc.com" autocomplete="off" maxlength="200"/>
                                <span class="help-text">控制台应用管理页面显示的 apiServer，留空默认使用 https://cap.dingxiang-inc.com</span>
                            </div>
                        </div>
                    </div>

                    <div data-verify-provider="geetest" style="<?php echo $verifyProviderValue === 'geetest' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">极验 Captcha ID</label>
                                <input type="text" name="geetest_captcha_id" value="<?php echo htmlspecialchars($conf['geetest_captcha_id'] ?? ''); ?>" class="form-control" placeholder="请输入 GeeTest Captcha ID" autocomplete="off" maxlength="128"/>
                                <span class="help-text">极验后台行为验业务场景生成的 captcha_id</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">极验 Captcha Key</label>
                                <input type="password" name="geetest_captcha_key" value="<?php echo htmlspecialchars($conf['geetest_captcha_key'] ?? ''); ?>" class="form-control" placeholder="请输入 GeeTest Captcha Key" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">仅保存在服务端，用于计算 sign_token 并二次校验</span>
                            </div>
                        </div>
                    </div>

                    <div data-verify-provider="turnstile" style="<?php echo $verifyProviderValue === 'turnstile' ? '' : 'display:none;'; ?>">
                        <div class="form-row two-col">
                            <div class="form-group">
                                <label class="form-label">Turnstile Site Key</label>
                                <input type="text" name="turnstile_sitekey" value="<?php echo htmlspecialchars($conf['turnstile_sitekey'] ?? ''); ?>" class="form-control" placeholder="请输入 Turnstile Site Key" autocomplete="off" maxlength="128"/>
                                <span class="help-text">Cloudflare 控制台 Turnstile 站点公钥</span>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Turnstile Secret Key</label>
                                <input type="password" name="turnstile_secretkey" value="<?php echo htmlspecialchars($conf['turnstile_secretkey'] ?? ''); ?>" class="form-control" placeholder="请输入 Turnstile Secret Key" autocomplete="new-password" maxlength="128"/>
                                <span class="help-text">Cloudflare 控制台 Turnstile 站点密钥，仅保存在服务端</span>
                            </div>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">消息发送频率限制</label>
                            <div class="input-group">
                                <input type="number" name="message_rate_limit" value="<?php echo $messageRateLimitValue; ?>" class="form-control" min="0" max="1000" step="1" required/>
                                <span class="input-addon">条 / 分钟</span>
                            </div>
                            <span class="help-text">每个用户每分钟允许向管理员直接发送的消息数量，超出后需完成人机验证才能继续发送；0 表示不限制</span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存设置
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer info-footer">
                <i class="fa fa-info-circle"></i>
                <span>
                    顶象控制台：<a href="https://www.dingxiang-inc.com/" target="_blank" rel="noreferrer">点此进入</a> &nbsp;|&nbsp;
                    极验控制台：<a href="https://console.geetest.com/" target="_blank" rel="noreferrer">点此进入</a> &nbsp;|&nbsp;
                    Cloudflare 控制台：<a href="https://dash.cloudflare.com/" target="_blank" rel="noreferrer">点此进入</a>
                </span>
            </div>
        </div>

        <?php elseif($mod=='account'):
            if(isset($_POST['do']) && $_POST['do']=='submit'){
                if(!checkRefererHost())exit;
                include_once(ROOT."security_password.php");
                $user=$_POST['user'];
                $oldpwd=$_POST['oldpwd'];
                $newpwd=$_POST['newpwd'];
                $newpwd2=$_POST['newpwd2'];
                if($user==null)showmsg('用户名不能为空！',3);
                saveSetting('admin_user',$user);
                if(!empty($newpwd) && !empty($newpwd2)){
                    $stored_password = $conf['admin_pwd'];
                    $password_valid = false;
                    if (is_password_hash($stored_password)) {
                        $password_valid = password_verify_bcrypt($oldpwd, $stored_password);
                    } else {
                        $password_valid = ($oldpwd === $stored_password);
                    }
                    if(!$password_valid)showmsg('旧密码不正确！',3);
                    if($newpwd!=$newpwd2)showmsg('两次输入的密码不一致！',3);
                    $new_hash = password_hash_bcrypt($newpwd);
                    saveSetting('admin_pwd',$new_hash);
                }
                showmsg('修改成功！请重新登录',1);
            }
        ?>
        
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-lock"></i> 管理员账号设置</h3>
            </div>
            <div class="card-body">
                <form action="./set.php?mod=account" method="post" class="settings-form">
                    <input type="hidden" name="do" value="submit"/>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">用户名</label>
                            <input type="text" name="user" value="<?php echo htmlspecialchars($conf['admin_user']); ?>" class="form-control" required placeholder="请输入管理员用户名"/>
                            <span class="help-text">登录后台管理系统的用户名</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">旧密码</label>
                            <input type="password" name="oldpwd" value="" class="form-control" placeholder="请输入当前的管理员密码"/>
                            <span class="help-text">修改密码时需要验证旧密码</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">新密码</label>
                            <input type="password" name="newpwd" value="" class="form-control" placeholder="不修改请留空"/>
                            <span class="help-text">设置新密码，至少6位字符</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">确认新密码</label>
                            <input type="password" name="newpwd2" value="" class="form-control" placeholder="不修改请留空"/>
                            <span class="help-text">再次输入新密码以确认</span>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fa fa-save"></i> 保存修改
                        </button>
                    </div>
                </form>
            </div>
            <div class="card-footer warning-footer">
                <i class="fa fa-exclamation-triangle"></i>
                <span>修改账号密码后需要重新登录，请牢记您的新密码！</span>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>

var items = $("select[default]");
for (i = 0; i < items.length; i++) {
    $(items[i]).val($(items[i]).attr("default")||0);
}

function syncVerifyProviderConfig() {
    var provider = $("select[name='verify_provider']").val();
    $("[data-verify-provider]").each(function() {
        $(this).toggle($(this).attr("data-verify-provider") === provider);
    });
}

$("select[name='verify_provider']").on('change', syncVerifyProviderConfig);
syncVerifyProviderConfig();


function saveSetting(obj){
    var ii = layer.load(2, {shade:[0.1,'#fff']});
    $.ajax({
        type : 'POST',
        url : 'ajax.php?act=set',
        data : $(obj).serialize() + '&csrf_token=' + encodeURIComponent($('[name="csrf_token"]').val() || ''),
        dataType : 'json',
        success : function(data) {
            layer.close(ii);
            if(data.code == 0){
                layer.msg('设置保存成功！', {
                    icon: 1,
                    time: 1400
                }, function(){
                  window.location.reload()
                });
            }else{
                layer.msg(data.msg, {icon: 2})
            }
        },
        error:function(data){
            layer.msg('服务器错误', {icon: 2});
            return false;
        }
    });
    return false;
}


$("select[name='quicklogin']").change(function(){
    if($(this).val() == 1){
        $("#quicklogin_config").show();
    }else{
        $("#quicklogin_config").hide();
    }
});


$("select[name='green_check']").change(function(){
    if($(this).val() == 1){
        $("#green_aliyun").show();
        $("#green_qcloud").hide();
    }else if($(this).val() == 2){
        $("#green_aliyun").hide();
        $("#green_qcloud").show();
    }else{
        $("#green_aliyun").hide();
        $("#green_qcloud").hide();
    }
});

$("select[name='green_check_porn']").change(function(){
    if($(this).val() == 1){
        $("#green_check_porn_").show();
    }else{
        $("#green_check_porn_").hide();
    }
});

$("select[name='green_check_terrorism']").change(function(){
    if($(this).val() == 1){
        $("#green_check_terrorism_").show();
    }else{
        $("#green_check_terrorism_").hide();
    }
});


function checkResetStatus() {
    var ii = layer.load(2, {shade:[0.1,'#fff']});
    $.ajax({
        type : 'POST',
        url : 'ajax.php?act=check_traffic_reset_status',
        data : {
            csrf_token: $('[name="csrf_token"]').val()
        },
        dataType : 'json',
        success : function(data) {
            layer.close(ii);
            if(data.code === 0){
                var html = '<h5>流量重置状态检查结果</h5>';
                html += '<table class="data-table">';
                html += '<thead><tr><th>检查项</th><th>状态</th><th>说明</th></tr></thead><tbody>';
                html += '<tr><td>配置值</td><td>' + data.config.interval + '天</td><td>当前设置的重置周期</td></tr>';
                html += '<tr><td>用户总数</td><td>' + data.stats.total_users + '</td><td>系统中的用户数量</td></tr>';
                html += '<tr><td>有重置时间的用户</td><td>' + data.stats.users_with_reset + '</td><td>已设置重置基准的用户</td></tr>';
                html += '<tr><td>最近重置</td><td>' + data.stats.last_reset + '</td><td>最近一次重置时间</td></tr>';
                html += '</tbody></table>';
                
                if(data.issues.length > 0) {
                    html += '<h5 style="color:#f0ad4e;margin-top:15px;">发现的问题：</h5><ul style="color:#92400e;">';
                    for(var i = 0; i < data.issues.length; i++) {
                        html += '<li>' + data.issues[i] + '</li>';
                    }
                    html += '</ul>';
                } else {
                    html += '<h5 style="color:#10b981;margin-top:15px;"><i class="fa fa-check-circle"></i> 未发现问题</h5>';
                }
                
                document.getElementById('reset-status-info').innerHTML = html;
                document.getElementById('reset-status-info').style.display = 'block';
            }else{
                layer.msg('检查失败：' + data.msg, {icon: 2});
            }
        },
        error:function(){
            layer.close(ii);
            layer.msg('检查失败，请稍后重试', {icon: 2});
        }
    });
}


function fixResetIssues() {
    layer.confirm('确定要修复流量重置问题吗？<br>这将为所有没有重置时间的用户设置基准时间。', {
        btn: ['确定修复','取消']
    }, function(){
        var ii = layer.load(2, {shade:[0.1,'#fff']});
        $.ajax({
            type : 'POST',
            url : 'ajax.php?act=fix_traffic_reset',
            data : {
                csrf_token: $('[name="csrf_token"]').val()
            },
            dataType : 'json',
            success : function(data) {
                layer.close(ii);
                if(data.code === 0){
                    layer.msg('修复完成！修复了 ' + data.fixed_count + ' 个用户。', {
                        icon: 1,
                        time: 1400
                    }, function(){
                        checkResetStatus();
                    });
                }else{
                    layer.msg('修复失败：' + data.msg, {icon: 2});
                }
            },
            error:function(){
                layer.close(ii);
                layer.msg('修复失败，请稍后重试', {icon: 2});
            }
        });
    });
}
</script>

<style>

.settings-content {
    animation: fadeIn 0.4s ease-out;
}

.settings-form {
    max-width: 900px;
}

.form-row {
    margin-bottom: 24px;
}

.form-row.two-col {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-label {
    font-size: 14px;
    font-weight: 600;
    color: var(--text-primary);
}

.help-text {
    font-size: 12px;
    color: var(--text-muted);
    line-height: 1.5;
}

.input-group {
    display: flex;
}

.input-group .form-control {
    border-radius: var(--border-radius) 0 0 var(--border-radius);
    flex: 1;
}

.input-addon {
    height: 42px;
    padding: 0 16px;
    background: var(--gray-100);
    border: 1px solid var(--border-color);
    border-left: none;
    border-radius: 0 var(--border-radius) var(--border-radius) 0;
    display: flex;
    align-items: center;
    color: var(--text-secondary);
    font-size: 14px;
    font-weight: 500;
}

.form-actions {
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid var(--border-color);
}

.form-actions .btn {
    min-width: 140px;
}


.checkbox-group {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
}

.checkbox-item {
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    padding: 8px 12px;
    background: var(--gray-50);
    border-radius: var(--border-radius);
    border: 1px solid var(--border-color);
    transition: all var(--transition-fast);
}

.checkbox-item:hover {
    background: var(--gray-100);
    border-color: var(--primary-color);
}

.checkbox-item input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--primary-color);
}

.checkbox-item .checkmark {
    font-size: 14px;
    color: var(--text-primary);
}

.checkbox-item .checkmark i {
    margin-right: 4px;
}


.provider-config {
    margin-top: 24px;
    padding: 24px;
    background: var(--gray-50);
    border-radius: var(--border-radius-lg);
    border: 1px solid var(--border-color);
}

.config-section h4 {
    margin: 0 0 20px 0;
    font-size: 16px;
    color: var(--text-primary);
    display: flex;
    align-items: center;
    gap: 8px;
}

.config-section h4 i {
    color: var(--primary-color);
}

.checkbox-config {
    margin-top: 16px;
    padding: 16px;
    background: var(--bg-card);
    border-radius: var(--border-radius);
    border: 1px solid var(--border-color);
}


.btn-group-inline {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.status-info-box {
    margin-top: 16px;
    padding: 16px;
    background: var(--bg-card);
    border-radius: var(--border-radius);
    border: 1px solid var(--border-color);
}

.status-info-box h5 {
    margin: 0 0 12px 0;
    font-size: 14px;
    color: var(--text-primary);
}


.ip-type-info {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

.ip-type-item {
    padding: 16px;
    background: var(--gray-50);
    border-radius: var(--border-radius);
    border-left: 3px solid var(--primary-color);
}

.ip-type-name {
    font-weight: 600;
    color: var(--primary-color);
    font-size: 14px;
}

.ip-type-item p {
    margin: 4px 0 0 0;
    font-size: 13px;
    color: var(--text-secondary);
}


.api-redirect-notice {
    display: flex;
    gap: 24px;
    padding: 10px 0;
}

.redirect-icon {
    flex-shrink: 0;
    width: 80px;
    height: 80px;
    background: #f8f9fb;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.redirect-icon i {
    font-size: 36px;
    color: #e09145;
}

.redirect-content {
    flex: 1;
    min-width: 0;
}

.redirect-content h4 {
    margin: 0 0 10px;
    font-size: 17px;
    font-weight: 600;
    color: var(--text-primary);
}

.redirect-content p {
    color: var(--text-secondary);
    font-size: 14px;
    line-height: 1.7;
    margin: 0 0 16px;
}

.redirect-info-box {
    background: #f8f9fb;
    border-radius: 10px;
    padding: 18px 20px;
    margin-bottom: 20px;
    border: 1px solid #eef0f4;
}

.info-label {
    display: block;
    font-size: 14px;
    font-weight: 600;
    color: #10b981;
    margin-bottom: 10px;
}

.info-label i {
    margin-right: 6px;
}

.info-list {
    margin: 0;
    padding-left: 20px;
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 6px 20px;
}

.info-list li {
    font-size: 13px;
    color: #555;
    line-height: 1.6;
}

.redirect-link-box {
    text-align: center;
    padding: 20px;
    background: #fffbf0;
    border: 1px solid #fde68a;
    border-radius: 10px;
}

.redirect-link-box p {
    margin: 0 0 12px;
}

.redirect-link-box strong {
    color: #92400e;
    font-size: 14px;
}

.redirect-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 28px;
    font-size: 15px;
    font-weight: 600;
    border-radius: 8px;
    background: #e09145;
    border-color: #e09145;
    color: #fff;
    text-decoration: none;
    transition: all 0.2s;
}

.redirect-btn:hover {
    background: #d4843a;
    border-color: #d4843a;
    color: #fff;
    text-decoration: none;
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(224, 145, 69, 0.3);
}

.redirect-hint {
    margin-top: 12px !important;
    font-size: 12px !important;
    color: #92400e !important;
}

.redirect-hint i {
    margin-right: 4px;
}

.redirect-hint code {
    background: #fde68a;
    padding: 2px 6px;
    border-radius: 3px;
    font-size: 12px;
    color: #92400e;
}


.info-footer,
.warning-footer {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 16px 24px;
    background: #eff6ff;
    border-top: 1px solid #bfdbfe;
    font-size: 13px;
    color: #1e40af;
}

.info-footer i {
    color: #3b82f6;
    font-size: 16px;
}

.warning-footer {
    background: #fffbeb;
    border-top-color: #fcd34d;
    color: #92400e;
}

.warning-footer i {
    color: #f59e0b;
}

.info-footer a {
    color: #2563eb;
    text-decoration: underline;
}


@media (max-width: 767px) {
    .form-row.two-col {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    
    .api-redirect-notice {
        padding: 32px 20px;
    }

    .redirect-icon {
        width: 64px;
        height: 64px;
        font-size: 28px;
        margin-bottom: 16px;
    }

    .notice-title {
        font-size: 18px;
    }

    .notice-text {
        font-size: 14px;
        line-height: 1.7;
    }

    .info-list li {
        font-size: 13px;
        padding: 8px 12px;
    }

    .notice-action {
        flex-direction: column;
        gap: 12px;
        align-items: stretch;
    }

    .btn-doc-link {
        width: 100%;
        justify-content: center;
    }

    .link-placeholder-tip {
        text-align: center;
    }
}
.ip-settings-page{max-width:1050px}.ip-settings-intro{display:flex;align-items:center;gap:16px;margin-bottom:22px;padding:22px 24px;border:1px solid #e3eaf2;border-radius:16px;background:#fff}.ip-settings-intro-icon{display:grid;width:46px;height:46px;flex:none;place-items:center;border-radius:13px;background:#e7f7f5;color:#0d9488;font-size:19px}.ip-settings-intro-copy{min-width:0;flex:1}.ip-settings-intro-copy h2{margin:0;color:#172b45;font-size:18px;font-weight:650}.ip-settings-intro-copy p{margin:5px 0 0;color:#6b7c91;font-size:13px;line-height:1.5}.ip-refresh-button{flex:none;padding:9px 13px;border:1px solid #dbe5ee;border-radius:9px;background:#fff;color:#42556d;font-size:13px}.ip-refresh-button:hover:not(:disabled){border-color:#0d9488;color:#0d827b}.ip-refresh-button:disabled{opacity:.6;cursor:wait}.ip-settings-form{max-width:none;padding:22px 24px;border:1px solid #e3eaf2;border-radius:16px;background:#fff}.ip-detection-status{margin-bottom:14px;color:#6b7c91;font-size:12px}.ip-detection-status i{margin-right:5px}.ip-detection-status.is-success{color:#0d827b}.ip-detection-status.is-error{color:#b42318}.ip-source-list{display:grid;gap:10px}.ip-source-option{display:grid;grid-template-columns:20px minmax(0,1fr) minmax(220px,.7fr);align-items:center;gap:14px;padding:16px;border:1px solid #e3eaf2;border-radius:12px;background:#fff;cursor:pointer;transition:border-color .15s,background .15s}.ip-source-option:hover{border-color:#b9d7d5;background:#fbfefd}.ip-source-option.is-selected{border-color:#0d9488;background:#f4fbfa;box-shadow:inset 3px 0 #0d9488}.ip-source-option input{position:absolute;width:1px;height:1px;opacity:0}.ip-source-option:focus-within{outline:3px solid rgba(13,148,136,.18);outline-offset:2px}.ip-source-check{display:grid;width:18px;height:18px;place-items:center;border:1.5px solid #c6d2df;border-radius:50%;color:transparent;font-size:10px}.ip-source-option.is-selected .ip-source-check{border-color:#0d9488;background:#0d9488;color:#fff}.ip-source-main,.ip-source-result{display:flex;min-width:0;flex-direction:column;gap:4px}.ip-source-name{color:#22364f;font-size:14px;font-weight:650}.ip-source-description,.ip-source-city{color:#718198;font-size:12px;line-height:1.5}.ip-source-result{align-items:flex-end;text-align:right}.ip-source-ip{max-width:100%;overflow-wrap:anywhere;color:#0d827b;font-family:Consolas,monospace;font-size:13px;font-weight:600}.ip-settings-note{display:flex;align-items:flex-start;gap:9px;margin-top:16px;padding:12px 14px;border-radius:10px;background:#f7f9fc;color:#697b90;font-size:12px;line-height:1.6}.ip-settings-note i{margin-top:2px;color:#8295ab}.ip-settings-actions{display:flex;justify-content:flex-end;margin-top:18px}.ip-settings-actions .btn{min-width:130px;border-radius:9px}.ip-settings-actions .btn i{margin-right:5px}
@media(max-width:680px){.ip-settings-intro{align-items:flex-start;flex-wrap:wrap;padding:17px}.ip-settings-intro-copy{flex-basis:calc(100% - 64px)}.ip-refresh-button{margin-left:62px}.ip-settings-form{padding:16px}.ip-source-option{grid-template-columns:20px minmax(0,1fr);gap:10px;padding:13px}.ip-source-result{grid-column:2;align-items:flex-start;text-align:left;padding-top:8px;border-top:1px solid #edf1f5}.ip-settings-actions .btn{width:100%}}
</style>

</body>
</html>

