<?php ?>
        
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
                <div class="form-group">
                    <label class="form-label" for="trusted-proxy-ips">可信代理 IP</label>
                    <textarea class="form-control" id="trusted-proxy-ips" name="trusted_proxy_ips" rows="3" placeholder="例如 192.0.2.10，每行或用逗号分隔"><?php echo htmlspecialchars((string) ($conf['trusted_proxy_ips'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <span class="help-text">只有 REMOTE_ADDR 命中这里配置的代理地址时，系统才会读取转发请求头。留空时仅使用 Remote Address。</span>
                </div>
                <div class="ip-settings-note"><i class="fa fa-info-circle"></i><span>转发请求头可能被伪造。使用 CDN 或反向代理时，请确保服务器只信任已配置的代理。</span></div>
                <div class="ip-settings-actions"><button type="submit" class="btn btn-primary"><i class="fa fa-save"></i> 保存设置</button></div>
            </form>
        </section>
        <script src="<?php echo asset_url('js/admin-set-ip.js', '../assets/'); ?>"></script>

        