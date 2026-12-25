<?php ?>
        <form onsubmit="return saveSetting(this)" method="post" class="settings-form">
        <div class="card">
            <div class="card-header">
                <h3><i class="fa fa-hdd-o"></i> 用户存储与流量配额设置</h3>
            </div>
            <div class="card-body">
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">用户默认存储配额</label>
                            <div class="input-group">
                                <input type="text" name="user_storage_quota" value="<?php echo htmlspecialchars($conf['user_storage_quota'] ?? '0'); ?>" class="form-control" placeholder="0为不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">每个用户默认可使用的存储空间大小（0为不限制）</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">用户默认流量配额</label>
                            <div class="input-group">
                                <input type="text" name="user_traffic_quota" value="<?php echo htmlspecialchars($conf['user_traffic_quota'] ?? '0'); ?>" class="form-control" placeholder="0为不限制"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">流量是指他人下载、预览用户分享文件所消耗的流量（本人下载及WebDAV本人下载不计入；0为不限制）</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">默认流量配额自动重置周期</label>
                            <div class="input-group">
                                <input type="text" name="traffic_quota_reset_interval" value="<?php echo htmlspecialchars($conf['traffic_quota_reset_interval'] ?? '30'); ?>" class="form-control" placeholder="默认30天"/>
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
                <h3><i class="fa fa-bar-chart"></i> 流量日志、预警与监控</h3>
            </div>
            <div class="card-body">
                <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">启用流量日志记录</label>
                            <select class="form-control" name="traffic_log_enabled" default="<?php echo $conf['traffic_log_enabled'] ?? '1'?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">开启后将记录他人下载与预览的流量日志（异常流量检测依赖此日志）</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">启用资源与异常预警</label>
                            <select class="form-control" name="traffic_alert_enabled" default="<?php echo $conf['traffic_alert_enabled'] ?? '1'?>">
                                <option value="0">关闭</option>
                                <option value="1">开启</option>
                            </select>
                            <span class="help-text">当用户流量/存储即将耗尽或流量消耗异常时，自动发送站内信和邮件提醒</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">配额预警阈值</label>
                            <div class="input-group">
                                <input type="text" name="traffic_alert_threshold" value="<?php echo htmlspecialchars($conf['traffic_alert_threshold'] ?? '80'); ?>" class="form-control" placeholder="默认80"/>
                                <span class="input-addon">%</span>
                            </div>
                            <span class="help-text">当流量或存储使用达到配额的此百分比时触发站内信和邮件预警</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">启用异常流量检测</label>
                            <select class="form-control" name="traffic_anomaly_detection" default="<?php echo $conf['traffic_anomaly_detection'] ?? '1'?>">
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
                            <span class="help-text">在时间窗口内访问达到此次数视为异常（0为不限制）</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">异常平均流量阈值</label>
                            <div class="input-group">
                                <input type="text" name="traffic_anomaly_avg_size" value="<?php echo htmlspecialchars($conf['traffic_anomaly_avg_size'] ?? '100'); ?>" class="form-control" placeholder="默认100"/>
                                <span class="input-addon">MB</span>
                            </div>
                            <span class="help-text">窗口内访问至少3次且平均单次流量超过此值视为异常（0为不限制）</span>
                        </div>
                    </div>

                    <div class="form-row two-col">
                        <div class="form-group">
                            <label class="form-label">登录用户异常封禁</label>
                            <select class="form-control" name="user_anomaly_ban_enabled" default="<?php echo $conf['user_anomaly_ban_enabled'] ?? '0'?>">
                                <option value="0">关闭（仅记录日志并预警）</option>
                                <option value="1">开启（临时封禁账号）</option>
                            </select>
                            <span class="help-text">登录用户恶意刷流量时是否临时封禁账号，到期自动解封</span>
                        </div>
                        <div class="form-group">
                            <label class="form-label">用户异常封禁时长</label>
                            <div class="input-group">
                                <input type="text" name="user_anomaly_ban_duration" value="<?php echo htmlspecialchars($conf['user_anomaly_ban_duration'] ?? '86400'); ?>" class="form-control" placeholder="默认86400"/>
                                <span class="input-addon">秒</span>
                            </div>
                            <span class="help-text">用户被临时封禁的时间长度（86400秒=24小时）</span>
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
            </div>
        </div>
        </form>

        