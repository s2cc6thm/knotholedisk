<?php
$nosession = true;
$nosecu = true;
include __DIR__ . '/includes/common.php';
$manifest = require __DIR__ . '/includes/api_manifest.php';
$baseUrl = marketplace_base_url();
$docTitle = 'API 接口文档 - ' . (string)($conf['title'] ?? '');
$esc = function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$moduleEnabled = function (string $code) use ($conf): bool {
    $key = 'api_module_' . $code;
    if (!array_key_exists($key, $conf)) return true;
    $value = trim((string)$conf[$key]);
    return $value === '' || $value === '1';
};
$apiEnabled = !empty($conf['api_open']) && (string)$conf['api_open'] === '1';
$moduleActions = [];
foreach ($manifest['actions'] as $actionName => $actionMeta) {
    $moduleActions[$actionMeta['module']][] = [$actionName, $actionMeta];
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $esc($docTitle); ?></title>
    <link rel="stylesheet" href="https://s4.zstatic.net/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">
    <link rel="stylesheet" href="<?php echo asset_url('css/api_doc.css', 'assets/'); ?>">
</head>
<body>
<div class="api-doc-wrapper">
    <header class="api-header">
        <div class="api-header-inner">
            <div>
                <span class="api-eyebrow"><i class="fa fa-code"></i> SYSTEM API DOCUMENTATION</span>
                <h1><?php echo $esc($conf['title'] ?? ''); ?> API 接口文档</h1>
                <p class="api-version">接口版本 v<?php echo $esc($manifest['version']); ?> · 统一入口 <code><?php echo $esc($baseUrl . 'api.php'); ?></code></p>
            </div>
            <div class="api-header-actions">
                <span class="api-status <?php echo $apiEnabled ? 'is-on' : 'is-off'; ?>"><i class="fa fa-circle"></i> <?php echo $apiEnabled ? '系统 API 已开启' : '系统 API 当前未开启'; ?></span>
                <a href="./" class="api-home-link"><i class="fa fa-home"></i> 返回首页</a>
            </div>
        </div>
    </header>

    <div class="api-doc-body">
        <aside class="api-sidebar">
            <div class="sidebar-title">接口目录</div>
            <ul class="sidebar-nav">
                <li><a href="#overview"><i class="fa fa-info-circle"></i> 概述与接入方式</a></li>
                <li><a href="#request"><i class="fa fa-paper-plane"></i> 请求规范</a></li>
                <li><a href="#response"><i class="fa fa-exchange"></i> 响应与错误码</a></li>
                <li><a href="#flows"><i class="fa fa-credit-card"></i> 上传与支付流程</a></li>
                <li><a href="#objects"><i class="fa fa-cube"></i> 公共对象说明</a></li>
                <li class="sidebar-divider"></li>
                <?php foreach ($manifest['modules'] as $moduleCode => $moduleMeta): ?>
                <li><a href="#module-<?php echo $esc($moduleCode); ?>"><i class="fa fa-folder-o"></i> <?php echo $esc($moduleMeta['title']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </aside>

        <main class="api-content">
            <section id="overview" class="api-section">
                <h2><i class="fa fa-info-circle"></i> 概述与接入方式</h2>
                <div class="api-block">
                    <p>本文档描述当前系统的全部对外 API。所有接口统一通过一个入口调用，不再按版本区分接口文件。</p>
                    <div class="api-highlight-grid">
                        <div class="api-highlight">
                            <span>统一基础地址</span>
                            <code><?php echo $esc($baseUrl . 'api.php'); ?></code>
                        </div>
                        <div class="api-highlight">
                            <span>调用格式</span>
                            <code>api.php?action=接口名</code>
                        </div>
                        <div class="api-highlight">
                            <span>接口数量</span>
                            <strong><?php echo count($manifest['actions']); ?> 个</strong>
                        </div>
                    </div>
                    <p>所有接口均需要已登录用户身份。仅以下 3 个接口无需 Token：<code>login</code>、<code>register</code>、<code>register_send_code</code>。登录或注册成功后返回 Token，请求其余接口时在 HTTP 请求头中携带：</p>
                    <div class="code-block"><pre>Authorization: Bearer &lt;token&gt;</pre></div>
                    <p>Token 为无状态令牌，自签发起 <strong>30 天</strong>内有效；修改密码后旧 Token 会立即失效。本 API 不接受 Cookie 登录态，也不接受 URL 或表单中的 Token。</p>
                    <p>系统按模块控制接口开放状态，管理员可在后台“系统 API 设置”中分别开关总开关与各模块开关。总开关或所属模块关闭时，接口返回错误码 <code>-5</code>。</p>
                </div>
            </section>

            <section id="request" class="api-section">
                <h2><i class="fa fa-paper-plane"></i> 请求规范</h2>
                <div class="api-block">
                    <ul class="api-rule-list">
                        <li><code>action</code> 必填，用于指定接口，可放在查询参数或请求体中。</li>
                        <li>GET 接口参数放在查询字符串中；POST 接口支持 <code>application/x-www-form-urlencoded</code>、<code>application/json</code> 和 <code>multipart/form-data</code>（上传文件、上传分块、提现二维码）。</li>
                        <li>数组参数（如 <code>file_ids</code>、<code>folder_ids</code>）使用 JSON 数组；表单提交时使用同名多值字段。</li>
                        <li>时间字段使用服务器本地时间字符串 <code>YYYY-MM-DD HH:MM:SS</code>；时间戳字段（如 Token 过期时间）使用 Unix 秒。</li>
                        <li>文件大小默认以字节返回，同时提供带 <code>_formatted</code> 后缀的展示值。</li>
                        <li>分页参数为 <code>page</code>（默认 1）和 <code>limit</code>（默认 20，最大 100），分页响应包含 <code>page</code>、<code>limit</code>、<code>total</code>、<code>total_page</code>。</li>
                        <li>浏览器跨域调用时，服务端按后台配置的来源域名白名单校验 <code>Origin</code> 或 <code>Referer</code>，并支持 <code>OPTIONS</code> 预检；App、CLI 与服务端调用无需携带来源头。</li>
                    </ul>
                    <h3>调用示例</h3>
                    <div class="code-block"><pre>curl -X POST "<?php echo $esc($baseUrl . 'api.php'); ?>?action=login" \
  -H "Content-Type: application/json" \
  -d '{"username":"demo","password":"secret123"}'</pre></div>
                    <div class="code-block"><pre>curl "<?php echo $esc($baseUrl . 'api.php'); ?>?action=file_list&amp;folder_id=0&amp;page=1" \
  -H "Authorization: Bearer &lt;token&gt;"</pre></div>
                    <div class="code-block"><pre>curl -X POST "<?php echo $esc($baseUrl . 'api.php'); ?>?action=upload_prepare" \
  -H "Authorization: Bearer &lt;token&gt;" \
  -H "Content-Type: application/json" \
  -d '{"name":"photo.png","hash":"32位MD5","size":102400,"folder_id":0}'</pre></div>
                </div>
            </section>

            <section id="response" class="api-section">
                <h2><i class="fa fa-exchange"></i> 响应与错误码</h2>
                <div class="api-block">
                    <p>所有接口返回 HTTP 200 的 JSON，业务结果由 <code>code</code> 判断。响应结构固定为：</p>
                    <div class="code-block"><pre>{
  "code": 0,
  "msg": "ok",
  "data": { ... }
}</pre></div>
                    <p><code>code=0</code> 表示成功，<code>data</code> 为接口数据；<code>code&lt;0</code> 表示失败，<code>msg</code> 为可直接展示给用户的中文说明，<code>data</code> 为 <code>null</code>。</p>
                    <table class="api-table">
                        <thead><tr><th>错误码</th><th>含义</th><th>处理建议</th></tr></thead>
                        <tbody>
                            <tr><td><span class="badge badge-success">0</span></td><td>成功</td><td>读取 data</td></tr>
                            <tr><td><span class="badge badge-danger">-1</span></td><td>业务处理失败</td><td>展示 msg，按提示调整操作</td></tr>
                            <tr><td><span class="badge badge-danger">-2</span></td><td>参数缺失或格式错误</td><td>核对 action、必填参数及类型</td></tr>
                            <tr><td><span class="badge badge-danger">-3</span></td><td>未认证、Token 无效或过期</td><td>重新登录获取 Token</td></tr>
                            <tr><td><span class="badge badge-danger">-4</span></td><td>账号已被禁用</td><td>联系管理员</td></tr>
                            <tr><td><span class="badge badge-danger">-5</span></td><td>系统 API 或所属模块未开启</td><td>联系管理员在后台开启</td></tr>
                            <tr><td><span class="badge badge-danger">-6</span></td><td>资源不存在或无权限</td><td>确认资源 ID 属于当前用户</td></tr>
                            <tr><td><span class="badge badge-danger">-7</span></td><td>操作过于频繁</td><td>稍后重试</td></tr>
                            <tr><td><span class="badge badge-danger">-8</span></td><td>存储空间或配额不足</td><td>扩容后重试</td></tr>
                            <tr><td><span class="badge badge-danger">-9</span></td><td>服务器内部错误</td><td>稍后重试，持续失败请联系管理员</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section id="flows" class="api-section">
                <h2><i class="fa fa-credit-card"></i> 上传与支付流程</h2>
                <div class="api-block">
                    <h3>文件上传</h3>
                    <ol class="api-steps">
                        <li>客户端计算文件 MD5，调用 <code>upload_prepare</code>。</li>
                        <li>若返回 <code>mode="instant"</code> 且 <code>completed=true</code>，表示秒传完成，直接读取 <code>data.file</code>。</li>
                        <li>若返回 <code>mode="multipart"</code>，按 <code>chunk_size</code> 切片，依次调用 <code>upload_part</code> 上传 <code>chunk=1..chunks</code>，最后调用 <code>upload_complete</code>。</li>
                        <li>若返回 <code>mode="third"</code>，读取 <code>data.upload.url</code> 与 <code>data.upload.post</code> 将文件直传到云存储，完成后调用 <code>upload_complete</code>。</li>
                        <li>接口会校验 MD5、大小、存储配额、文件类型与每日上传数量；所有上传流程均以 <code>ticket</code> 关联，有效期为 2 小时。</li>
                    </ol>
                    <h3>支付流程（客户端处理方式）</h3>
                    <p>商城订单与付费文件订单统一返回以下字段，客户端按 <code>client_action</code> 处理：</p>
                    <table class="api-table">
                        <thead><tr><th>client_action</th><th>场景</th><th>客户端处理</th></tr></thead>
                        <tbody>
                            <tr><td><code>open_pay_url</code></td><td>易支付</td><td>使用系统浏览器或 WebView 打开 <code>pay_url</code> 完成付款；返回后通过对应订单详情接口轮询状态，直到 <code>status=paid</code>、<code>rejected</code> 或 <code>cancelled</code>。</td></tr>
                            <tr><td><code>pay_then_submit_paid</code></td><td>人工审核</td><td>展示 <code>qr_url</code> 与 <code>pay_remark</code>，用户付款后调用 <code>submit_endpoint</code> 指定的接口（商城为 <code>shop_order_submit_paid</code>，付费文件为 <code>file_order_submit_paid</code>）提交审核，再轮询订单详情接口等待结果。</td></tr>
                            <tr><td><code>wait_review</code></td><td>人工审核已提交</td><td>提示用户等待，轮询订单详情接口。</td></tr>
                        </tbody>
                    </table>
                    <p>钱包支付会立即扣款并完成订单，接口直接返回 <code>status="paid"</code> 或 <code>paid=true</code>，无需跳转。支付回调由服务端处理，客户端无需接收回调。</p>
                </div>
            </section>

            <section id="objects" class="api-section">
                <h2><i class="fa fa-cube"></i> 公共对象说明</h2>
                <?php foreach ($manifest['objects'] as $objectName => $objectMeta): ?>
                <div class="api-object">
                    <h3><code><?php echo $esc($objectName); ?></code> · <?php echo $esc($objectMeta['desc']); ?></h3>
                    <table class="api-table">
                        <thead><tr><th>字段</th><th>类型</th><th>说明</th></tr></thead>
                        <tbody>
                            <?php foreach ($objectMeta['fields'] as $field): ?>
                            <tr><td><code><?php echo $esc($field[0]); ?></code></td><td><?php echo $esc($field[1]); ?></td><td><?php echo $esc($field[2]); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endforeach; ?>
            </section>

            <?php foreach ($manifest['modules'] as $moduleCode => $moduleMeta): ?>
            <section id="module-<?php echo $esc($moduleCode); ?>" class="api-section">
                <div class="module-heading">
                    <div>
                        <h2><?php echo $esc($moduleMeta['title']); ?></h2>
                        <p><?php echo $esc($moduleMeta['desc']); ?></p>
                    </div>
                    <span class="module-code">module: <?php echo $esc($moduleCode); ?></span>
                    <span class="api-status <?php echo $moduleEnabled($moduleCode) && $apiEnabled ? 'is-on' : 'is-off'; ?>"><i class="fa fa-circle"></i> <?php echo $moduleEnabled($moduleCode) && $apiEnabled ? '当前可用' : '当前未开启'; ?></span>
                </div>
                <?php foreach ($moduleActions[$moduleCode] ?? [] as $entry): ?>
                <?php [$actionName, $actionMeta] = $entry; ?>
                <div class="api-endpoint" id="action-<?php echo $esc($actionName); ?>">
                    <div class="endpoint-header">
                        <span class="method method-<?php echo strtolower($esc($actionMeta['method'])); ?>"><?php echo $esc($actionMeta['method']); ?></span>
                        <span class="endpoint-url">api.php?action=<?php echo $esc($actionName); ?></span>
                        <span class="endpoint-auth <?php echo !empty($actionMeta['public']) ? 'is-public' : 'is-private'; ?>"><?php echo !empty($actionMeta['public']) ? '无需 Token' : '需要 Token'; ?></span>
                    </div>
                    <h3><?php echo $esc($actionMeta['title']); ?></h3>
                    <p class="endpoint-desc"><?php echo $esc($actionMeta['desc']); ?></p>

                    <h4>请求参数</h4>
                    <?php if (!empty($actionMeta['params'])): ?>
                    <div class="table-scroll">
                        <table class="api-table">
                            <thead><tr><th>参数名</th><th>类型</th><th>必填</th><th>说明</th></tr></thead>
                            <tbody>
                                <?php foreach ($actionMeta['params'] as $param): ?>
                                <tr>
                                    <td><code><?php echo $esc($param[0]); ?></code></td>
                                    <td><?php echo $esc($param[1]); ?></td>
                                    <td><?php echo $esc($param[2]); ?></td>
                                    <td><?php echo $esc($param[3]); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <p class="api-empty">无请求参数</p>
                    <?php endif; ?>

                    <h4>返回 data 字段</h4>
                    <div class="table-scroll">
                        <table class="api-table">
                            <thead><tr><th>字段</th><th>类型</th><th>说明</th></tr></thead>
                            <tbody>
                                <?php foreach ($actionMeta['returns'] as $ret): ?>
                                <tr>
                                    <td><code><?php echo $esc($ret[0]); ?></code></td>
                                    <td><?php echo $esc($ret[1]); ?></td>
                                    <td><?php echo $esc($ret[2]); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>
            </section>
            <?php endforeach; ?>

            <footer class="api-footer">
                <p><i class="fa fa-file-text-o"></i> <?php echo $esc($conf['title'] ?? ''); ?> API 接口文档 v<?php echo $esc($manifest['version']); ?></p>
                <p>所有接口均以 <code><?php echo $esc($baseUrl . 'api.php'); ?></code> 为统一入口，如有疑问请联系管理员。</p>
            </footer>
        </main>
    </div>
</div>
<script src="<?php echo asset_url('js/api_doc.js', 'assets/'); ?>"></script>
</body>
</html>
