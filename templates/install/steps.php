<?php

declare(strict_types=1);

use RainbowDrive\Install\Installer;
use RainbowDrive\Support\View;

return static function (array $data): void {
    $step = (int) ($data['step'] ?? Installer::STEP_ENVIRONMENT);
    $isJump = !empty($data['isJump']);
    $errorMsg = (string) ($data['errorMsg'] ?? '');
    $sqlErrors = is_array($data['sqlErrors'] ?? null) ? $data['sqlErrors'] : [];
    $success = (int) ($data['success'] ?? 0);
    $lockStatus = !empty($data['lockStatus']);
    $hasExistingData = !empty($data['hasExistingData']);
    $mysqlVersion = (string) ($data['mysqlVersion'] ?? '');
    $formHost = (string) ($data['formHost'] ?? 'localhost');
    $formPort = (string) ($data['formPort'] ?? '3306');
    $formUser = (string) ($data['formUser'] ?? '');
    $formDatabase = (string) ($data['formDatabase'] ?? '');
    $dbconfig = is_array($data['dbconfig'] ?? null) ? $data['dbconfig'] : [];
    $envChecks = is_array($data['envChecks'] ?? null) ? $data['envChecks'] : [];
    $canInstall = !empty($data['canInstall']);
    $backToStep2Url = (string) ($data['backToStep2Url'] ?? '?step=2');
    $csrfToken = (string) ($data['csrfToken'] ?? '');
?>
                <?php if ($step === Installer::STEP_ENVIRONMENT): ?>
                  <ul class="cb-check-list">
                    <?php foreach ($envChecks as $check): ?>
                    <li class="cb-check-item">
                      <div class="cb-check-info">
                        <span class="cb-check-icon" aria-hidden="true">
                          <i class="fa <?= View::e($check['icon'] ?? '') ?>"></i>
                        </span>
                        <div class="cb-check-meta">
                          <span class="cb-check-name"><?= View::e($check['name'] ?? '') ?></span>
                          <span class="cb-check-detail"><?= View::e($check['detail'] ?? '') ?></span>
                        </div>
                      </div>
                      <span class="cb-status-pill is-<?= View::e($check['state'] ?? '') ?>">
                        <?php if (($check['state'] ?? '') === Installer::CHECK_OK): ?>
                        <i class="fa fa-check" aria-hidden="true"></i>
                        <?php elseif (($check['state'] ?? '') === Installer::CHECK_WARN): ?>
                        <i class="fa fa-exclamation" aria-hidden="true"></i>
                        <?php else: ?>
                        <i class="fa fa-times" aria-hidden="true"></i>
                        <?php endif; ?>
                        <span><?= View::e($check['badge'] ?? '') ?></span>
                      </span>
                    </li>
                    <?php endforeach; ?>
                  </ul>
                  <?php if (!$canInstall): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">环境检测未通过</span>
                      请先在服务器中修复标记为“不支持”的必需项，然后重新检测。
                    </div>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-alert is-info" role="status">
                    <i class="fa fa-info-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      安装完成后程序将自动写入 <strong>install/install.lock</strong> 锁定安装入口；如需重装请手动删除该文件。
                    </div>
                  </div>
                  <?php endif; ?>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=<?= Installer::STEP_ENVIRONMENT ?>">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新检测</span>
                    </a>
                    <?php if ($canInstall): ?>
                    <a class="cb-btn cb-btn-primary" href="?step=<?= Installer::STEP_DATABASE ?>">
                      <span>下一步</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                    <?php endif; ?>
                  </div>
                <?php elseif ($step === Installer::STEP_DATABASE): ?>
                  <?php if (defined('SAE_ACCESSKEY')): ?>
                  <div class="cb-install-alert is-info" role="status">
                    <i class="fa fa-cloud cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">检测到当前为 SAE 环境</span>
                      请先手动编辑网站根目录的 <strong>config.php</strong> 填好数据库连接信息，然后直接继续检测安装。
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=<?= Installer::STEP_ENVIRONMENT ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>上一步</span>
                    </a>
                    <a class="cb-btn cb-btn-primary" href="?step=<?= Installer::STEP_VERIFY ?>&amp;jump=1">
                      <span>检测已有配置</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </a>
                  </div>
                  <?php else: ?>
                  <form class="cb-install-form" id="installDbForm" action="?step=<?= Installer::STEP_VERIFY ?>" method="post">
                    <input type="hidden" name="csrf_token" value="<?= View::e($csrfToken) ?>">
                    <div class="cb-form-row cb-form-row--host">
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbHost">数据库地址</label>
                        <input class="cb-input" id="installDbHost" type="text" name="host" value="<?= View::e($formHost) ?>" placeholder="例如 localhost 或 127.0.0.1" autocomplete="off" required>
                      </div>
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbPort">数据库端口</label>
                        <input class="cb-input" id="installDbPort" type="number" name="port" min="<?= Installer::MYSQL_PORT_MIN ?>" max="<?= Installer::MYSQL_PORT_MAX ?>" value="<?= View::e($formPort) ?>" placeholder="3306" required>
                      </div>
                    </div>
                    <div class="cb-form-row">
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbUser">数据库用户名</label>
                        <input class="cb-input" id="installDbUser" type="text" name="user" value="<?= View::e($formUser) ?>" placeholder="输入 MySQL 用户名" autocomplete="username" required>
                      </div>
                      <div class="cb-field">
                        <label class="cb-field-label" for="installDbPwd">数据库密码</label>
                        <div class="cb-input-wrap">
                          <input class="cb-input cb-input--password" id="installDbPwd" type="password" name="pwd" placeholder="输入 MySQL 密码" autocomplete="current-password" required>
                          <button type="button" class="cb-pwd-toggle" id="installPwdToggle" aria-label="显示密码" title="显示密码">
                            <i class="fa fa-eye" aria-hidden="true"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                    <div class="cb-field">
                      <label class="cb-field-label" for="installDbName">数据库名称</label>
                      <input class="cb-input" id="installDbName" type="text" name="database" value="<?= View::e($formDatabase) ?>" placeholder="输入已创建的数据库名" autocomplete="off" required>
                    </div>
                    <div class="cb-install-actions">
                      <a class="cb-btn cb-btn-alt-secondary" href="?step=<?= Installer::STEP_ENVIRONMENT ?>">
                        <i class="fa fa-arrow-left" aria-hidden="true"></i>
                        <span>上一步</span>
                      </a>
                      <button type="submit" class="cb-btn cb-btn-primary">
                        <span>保存并检测</span>
                        <i class="fa fa-arrow-right" aria-hidden="true"></i>
                      </button>
                    </div>
                  </form>
                  <div class="cb-install-skip">
                    <span>已提前手动填写好 config.php？</span>
                    <a href="?step=<?= Installer::STEP_VERIFY ?>&amp;jump=1">跳过配置直接检测 <i class="fa fa-angle-right" aria-hidden="true"></i></a>
                  </div>
                  <?php endif; ?>
                <?php elseif ($step === Installer::STEP_VERIFY): ?>
                  <?php if ($errorMsg !== ''): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">数据库验证失败</span>
                      <?= View::e($errorMsg) ?>
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="<?= View::e($backToStep2Url) ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回修改</span>
                    </a>
                    <?php if ($isJump): ?>
                    <a class="cb-btn cb-btn-primary" href="?step=<?= Installer::STEP_VERIFY ?>&amp;jump=1">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新检测</span>
                    </a>
                    <?php endif; ?>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-alert is-success" role="status">
                    <i class="fa fa-check-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title"><?= View::e($isJump ? '数据库连接验证通过' : '数据库配置文件保存成功') ?></span>
                      连接正常，可以继续执行数据表初始化。
                    </div>
                  </div>
                  <div class="cb-meta-grid">
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">目标数据库</span>
                      <span class="cb-meta-value"><?= View::e($dbconfig['dbname'] ?? '') ?></span>
                    </div>
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">MySQL 版本</span>
                      <span class="cb-meta-value"><?= View::e($mysqlVersion !== '' ? $mysqlVersion : '已连接') ?></span>
                    </div>
                  </div>
                  <?php if ($hasExistingData): ?>
                  <div class="cb-install-alert is-warning" role="alert">
                    <i class="fa fa-exclamation-triangle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">检测到已有安装数据</span>
                      当前数据库已存在树洞网盘数据表。你可以跳过建表保留现有数据，或强制全新安装覆盖旧表。
                    </div>
                  </div>
                  <div class="cb-install-actions">
                    <button type="submit" class="cb-btn cb-btn-alt-danger" id="installForceBtn" form="installActionForm">
                      <i class="fa fa-trash-o" aria-hidden="true"></i>
                      <span>强制全新安装</span>
                    </button>
                    <button type="submit" class="cb-btn cb-btn-primary" form="installActionForm" formaction="?step=<?= Installer::STEP_INSTALL ?>&amp;jump=1">
                      <span>跳过建表并完成</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </button>
                  </div>
                  <?php else: ?>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="<?= View::e($backToStep2Url) ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回修改</span>
                    </a>
                    <button type="submit" class="cb-btn cb-btn-primary" form="installActionForm">
                      <span>立即安装数据表</span>
                      <i class="fa fa-arrow-right" aria-hidden="true"></i>
                    </button>
                  </div>
                  <?php endif; ?>
                  <?php endif; ?>
                <?php elseif ($step === Installer::STEP_INSTALL): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-times-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">数据表安装失败</span>
                      <?= View::e($errorMsg) ?>
                    </div>
                  </div>
                  <?php if ($sqlErrors !== []): ?>
                  <pre class="cb-error-log"><?= View::e(implode("\n", $sqlErrors)) ?></pre>
                  <?php endif; ?>
                  <div class="cb-install-actions">
                    <a class="cb-btn cb-btn-alt-secondary" href="?step=<?= Installer::STEP_DATABASE ?>">
                      <i class="fa fa-arrow-left" aria-hidden="true"></i>
                      <span>返回配置</span>
                    </a>
                    <button type="submit" class="cb-btn cb-btn-primary" form="installActionForm">
                      <i class="fa fa-refresh" aria-hidden="true"></i>
                      <span>重新安装</span>
                    </button>
                  </div>
                <?php elseif ($step === Installer::STEP_COMPLETE): ?>
                  <div class="cb-result-hero">
                    <div class="cb-feature-box">
                      <div class="cb-feature-box-inner is-earth">
                        <i class="fa fa-check" aria-hidden="true"></i>
                      </div>
                    </div>
                    <h2>树洞网盘安装成功</h2>
                    <p>
                      <?php if ($success > 0): ?>
                      已成功执行 <?= (int) $success ?> 条初始化 SQL 语句，系统现已准备就绪。
                      <?php else: ?>
                      已沿用现有数据库配置完成引导，系统现已准备就绪。
                      <?php endif; ?>
                    </p>
                  </div>
                  <div class="cb-meta-grid">
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">后台管理地址</span>
                      <span class="cb-meta-value"><a href="../admin/" target="_blank" rel="noopener">/admin/</a></span>
                    </div>
                    <div class="cb-meta-card">
                      <span class="cb-meta-label">默认管理员账号 / 密码</span>
                      <span class="cb-meta-value"><code>admin</code> / <code>123456</code></span>
                    </div>
                  </div>
                  <div class="cb-install-alert is-warning" role="status">
                    <i class="fa fa-shield cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      为了站点安全，请登录管理后台后第一时间修改默认管理员密码。
                    </div>
                  </div>
                  <?php if (!$lockStatus): ?>
                  <div class="cb-install-alert is-danger" role="alert">
                    <i class="fa fa-exclamation-circle cb-install-alert-icon" aria-hidden="true"></i>
                    <div class="cb-install-alert-content">
                      <span class="cb-install-alert-title">未能自动创建安装锁</span>
                      当前运行环境不支持本地文件写入，请手动在 <strong>/install/</strong> 目录中创建空文件 <strong>install.lock</strong>。
                    </div>
                  </div>
                  <?php endif; ?>
                  <div class="cb-install-actions cb-install-actions--center">
                    <a class="cb-btn cb-btn-primary" href="../">
                      <i class="fa fa-home" aria-hidden="true"></i>
                      <span>进入网站首页</span>
                    </a>
                    <a class="cb-btn cb-btn-alt-primary" href="../admin/">
                      <i class="fa fa-cog" aria-hidden="true"></i>
                      <span>管理后台</span>
                    </a>
                  </div>
                <?php endif; ?>
<?php
};
