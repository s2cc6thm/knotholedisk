<?php
chdir(dirname(__DIR__));
include 'includes/common.php';
if (!$islogin2) { header('Location: login.php'); exit; }
$csrf = $_SESSION['webdav_csrf'] ?? bin2hex(random_bytes(24));
$_SESSION['webdav_csrf'] = $csrf;
$flash = '';
$newCredentials = $_SESSION['webdav_new_credentials'] ?? null;
unset($_SESSION['webdav_new_credentials']);
$folders = $DB->getAll('SELECT folder_id,parent_id,name FROM pre_folder WHERE uid=:uid ORDER BY name ASC', [':uid'=>$uid]) ?: [];
$folderMap = [];
foreach ($folders as $folder) $folderMap[intval($folder['folder_id'])] = $folder;
$folderLabel = function ($folder) use ($folderMap) {
    $parts = [$folder['name']];
    $parentId = intval($folder['parent_id']);
    while ($parentId > 0 && isset($folderMap[$parentId]) && count($parts) < 64) {
        array_unshift($parts, $folderMap[$parentId]['name']);
        $parentId = intval($folderMap[$parentId]['parent_id']);
    }
    return implode('/', $parts);
};
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '') || !checkRefererHost()) {
        $flash = '请求验证失败，请刷新后重试。';
    } else {
        $action = $_POST['action'] ?? '';
        $accountId = intval($_POST['id'] ?? 0);
        $account = $accountId > 0 ? $DB->getRow('SELECT * FROM pre_webdav_account WHERE id=:id AND uid=:uid LIMIT 1', [':id'=>$accountId, ':uid'=>$uid]) : false;
        if ($action === 'create') {
            $name = trim($_POST['name'] ?? '');
            $rootId = intval($_POST['root_folder_id'] ?? -1);
            $rootValid = $rootId === 0 || $DB->getRow('SELECT folder_id FROM pre_folder WHERE folder_id=:id AND uid=:uid', [':id'=>$rootId, ':uid'=>$uid]);
            $nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
            if ($name === '' || $nameLength > 80 || !$rootValid) {
                $flash = '请填写名称并选择有效的同步目录。';
            } else {
                $password = bin2hex(random_bytes(24));
                $username = 'wdav' . intval($uid) . bin2hex(random_bytes(6));
                $saved = $DB->exec('INSERT INTO pre_webdav_account (uid,name,username,password_hash,root_folder_id,enabled,created_at,updated_at) VALUES (:uid,:name,:username,:hash,:root,1,NOW(),NOW())', [':uid'=>$uid, ':name'=>$name, ':username'=>$username, ':hash'=>password_hash($password, PASSWORD_DEFAULT), ':root'=>$rootId]);
                if ($saved === false) $flash = '创建失败，请稍后重试。';
                else {
                    $_SESSION['webdav_new_credentials'] = ['id'=>intval($DB->lastInsertId()), 'password'=>$password];
                    header('Location: webdav.php');
                    exit;
                }
            }
        } elseif ($action === 'rotate' && $account) {
            $password = bin2hex(random_bytes(24));
            $DB->exec('UPDATE pre_webdav_account SET password_hash=:hash,updated_at=NOW() WHERE id=:id AND uid=:uid', [':hash'=>password_hash($password, PASSWORD_DEFAULT), ':id'=>$accountId, ':uid'=>$uid]);
            $_SESSION['webdav_new_credentials'] = ['id'=>$accountId, 'password'=>$password];
            header('Location: webdav.php');
            exit;
        } elseif ($action === 'toggle' && $account) {
            $DB->exec('UPDATE pre_webdav_account SET enabled=:enabled,updated_at=NOW() WHERE id=:id AND uid=:uid', [':enabled'=>intval(!$account['enabled']), ':id'=>$accountId, ':uid'=>$uid]);
            header('Location: webdav.php');
            exit;
        } elseif ($action === 'delete' && $account) {
            $DB->exec('DELETE FROM pre_webdav_account WHERE id=:id AND uid=:uid', [':id'=>$accountId, ':uid'=>$uid]);
            header('Location: webdav.php');
            exit;
        } else $flash = '连接不存在或操作无效。';
    }
}
$accounts = $DB->getAll('SELECT * FROM pre_webdav_account WHERE uid=:uid ORDER BY id DESC', [':uid'=>$uid]) ?: [];
$newCredentialEntry = null;
if ($newCredentials) {
    foreach ($accounts as $entry) {
        if (intval($entry['id']) === intval($newCredentials['id'])) {
            $newCredentialEntry = $entry;
            break;
        }
    }
}
$scheme = is_https() ? 'https://' : 'http://';
$webdavUrl = $scheme . $_SERVER['HTTP_HOST'] . '/webdav/';
$title = 'WebDAV 同步 - ' . $conf['title'];
include SYSTEM_ROOT . 'header.php';
?>
<?php
$enabledCount = 0;
foreach ($accounts as $entry) {
    if (!empty($entry['enabled'])) {
        $enabledCount++;
    }
}
$flashIsError = $flash !== '' && (
    strpos($flash, '失败') !== false ||
    strpos($flash, '无效') !== false ||
    strpos($flash, '请填写') !== false ||
    strpos($flash, '不存在') !== false ||
    strpos($flash, '错误') !== false
);
?>
<link rel="stylesheet" href="../assets/css/webdav.css?v=1">
<link rel="stylesheet" href="../assets/css/user_center.css?v=10">
<main class="webdav-page">
    <?php $centerNavActive = 'webdav'; include __DIR__ . '/_center_nav.php'; ?>
    <section class="webdav-header">
        <div class="webdav-header-top">
            <a class="webdav-back" href="user_center.php"><i class="fa fa-angle-left" aria-hidden="true"></i><span>返回个人中心</span></a>
            <div class="webdav-header-chips">
                <span class="webdav-stat-chip">共 <?php echo count($accounts); ?> 个连接</span>
                <span class="webdav-stat-chip is-brand"><?php echo $enabledCount; ?> 个已启用</span>
            </div>
        </div>
        <div class="webdav-header-body">
            <div class="webdav-header-title">
                <span class="webdav-eyebrow"><i class="fa fa-exchange" aria-hidden="true"></i> WebDAV 同步</span>
                <h1>WebDAV 同步目录</h1>
                <p>为笔记软件、CCSwitch 等客户端分别创建独立连接，并将每个连接限制在指定目录内访问。</p>
            </div>
        </div>
        <div class="webdav-endpoint-box">
            <div class="webdav-endpoint-main">
                <span class="webdav-endpoint-label">WebDAV 服务地址</span>
                <span class="webdav-endpoint-url"><?php echo htmlspecialchars($webdavUrl); ?></span>
            </div>
            <button type="button" class="webdav-copy-btn" data-copy-value="<?php echo htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="连接地址" aria-label="复制 WebDAV 服务地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制地址</span></button>
        </div>
    </section>

    <?php if ($flash): ?>
    <div class="webdav-alert<?php echo $flashIsError ? ' is-error' : ''; ?>" role="alert">
        <i class="fa <?php echo $flashIsError ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>" aria-hidden="true"></i>
        <span><?php echo htmlspecialchars($flash); ?></span>
    </div>
    <?php endif; ?>

    <?php if ($newCredentialEntry): ?>
    <section class="webdav-secret" aria-live="polite">
        <div class="webdav-secret-head">
            <div class="webdav-secret-title">
                <h2><i class="fa fa-key" aria-hidden="true"></i><span><?php echo htmlspecialchars($newCredentialEntry['name']); ?> · 连接凭据已就绪</span></h2>
                <p>请立即保存此连接的密码，刷新或离开页面后将无法再次查看。</p>
            </div>
            <span class="webdav-once-badge"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> 密码仅显示一次</span>
        </div>
        <div class="webdav-secret-grid">
            <div class="webdav-secret-item">
                <span class="webdav-field-label"><i class="fa fa-link" aria-hidden="true"></i> 连接地址</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?php echo htmlspecialchars($webdavUrl); ?></span>
                    <button type="button" class="webdav-copy-btn" data-copy-value="<?php echo htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="连接地址" aria-label="复制新连接地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                </div>
            </div>
            <div class="webdav-secret-item">
                <span class="webdav-field-label"><i class="fa fa-user" aria-hidden="true"></i> 用户名</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?php echo htmlspecialchars($newCredentialEntry['username']); ?></span>
                    <button type="button" class="webdav-copy-btn" data-copy-value="<?php echo htmlspecialchars($newCredentialEntry['username'], ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="用户名" aria-label="复制新连接用户名"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                </div>
            </div>
            <div class="webdav-secret-item is-password">
                <span class="webdav-field-label"><i class="fa fa-lock" aria-hidden="true"></i> 访问密码（一次性明文）</span>
                <div class="webdav-copy-row">
                    <span class="webdav-code-value"><?php echo htmlspecialchars($newCredentials['password']); ?></span>
                    <button type="button" class="webdav-copy-btn is-primary" data-copy-value="<?php echo htmlspecialchars($newCredentials['password'], ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="访问密码" aria-label="复制访问密码"><i class="fa fa-copy" aria-hidden="true"></i><span>复制密码</span></button>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="webdav-card">
        <div class="webdav-card-head">
            <span class="webdav-card-icon"><i class="fa fa-plus" aria-hidden="true"></i></span>
            <h2>新增同步目录</h2>
            <span class="webdav-card-sub">按应用隔离权限与目录</span>
        </div>
        <div class="webdav-card-body">
            <form method="post" class="webdav-form">
                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                <input type="hidden" name="action" value="create">
                <div class="webdav-input-group">
                    <label for="webdavNameInput">连接名称</label>
                    <input id="webdavNameInput" class="webdav-input" name="name" maxlength="80" placeholder="例如：Obsidian、CCSwitch" required>
                </div>
                <div class="webdav-input-group">
                    <label for="webdavFolderSelect">允许访问的目录</label>
                    <select id="webdavFolderSelect" class="webdav-select" name="root_folder_id">
                        <option value="0">整个个人空间</option>
                        <?php foreach ($folders as $folder): ?>
                        <option value="<?php echo intval($folder['folder_id']); ?>"><?php echo htmlspecialchars($folderLabel($folder)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="webdav-btn webdav-btn-primary"><i class="fa fa-plus-circle" aria-hidden="true"></i><span>创建连接</span></button>
            </form>
        </div>
    </section>

    <section aria-label="已配置连接">
        <div class="webdav-list-head">
            <div class="webdav-list-title">
                <h2>已配置连接</h2>
                <span class="webdav-count-pill"><?php echo count($accounts); ?></span>
            </div>
        </div>

        <?php if (!$accounts): ?>
        <div class="webdav-empty">
            <span class="webdav-empty-icon"><i class="fa fa-folder-open-o" aria-hidden="true"></i></span>
            <h3>还没有配置同步目录</h3>
            <p>使用上方表单为每个客户端创建连接并选择对应目录，既方便管理凭据，也能随时停用或重置密码。</p>
        </div>
        <?php else: ?>
        <div class="webdav-list">
            <?php foreach ($accounts as $entry):
                $rootPath = '';
                if (intval($entry['root_folder_id']) > 0 && isset($folderMap[intval($entry['root_folder_id'])])) {
                    $rootPath = $folderLabel($folderMap[intval($entry['root_folder_id'])]);
                }
                $isEnabled = !empty($entry['enabled']);
            ?>
            <details class="webdav-account<?php echo $isEnabled ? '' : ' is-disabled'; ?>">
                <summary class="webdav-account-summary">
                    <span class="webdav-account-icon"><i class="fa fa-hdd-o" aria-hidden="true"></i></span>
                    <span class="webdav-account-main">
                        <span class="webdav-account-name-row">
                            <span class="webdav-account-name"><?php echo htmlspecialchars($entry['name']); ?></span>
                            <span class="webdav-status <?php echo $isEnabled ? '' : 'off'; ?>"><?php echo $isEnabled ? '已启用' : '已停用'; ?></span>
                        </span>
                        <span class="webdav-account-scope"><i class="fa fa-folder-o" aria-hidden="true"></i> <?php echo htmlspecialchars($rootPath ?: '整个个人空间'); ?></span>
                    </span>
                    <span class="webdav-account-toggle" aria-hidden="true"><i class="fa fa-angle-down"></i></span>
                </summary>

                <div class="webdav-account-body">
                    <div class="webdav-kv-grid">
                        <div class="webdav-kv">
                            <span class="webdav-kv-label"><i class="fa fa-link" aria-hidden="true"></i> 连接地址</span>
                            <div class="webdav-copy-row">
                                <span class="webdav-code-value"><?php echo htmlspecialchars($webdavUrl); ?></span>
                                <button type="button" class="webdav-copy-btn" data-copy-value="<?php echo htmlspecialchars($webdavUrl, ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="连接地址" aria-label="复制连接地址"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                            </div>
                        </div>
                        <div class="webdav-kv">
                            <span class="webdav-kv-label"><i class="fa fa-user" aria-hidden="true"></i> 用户名</span>
                            <div class="webdav-copy-row">
                                <span class="webdav-code-value"><?php echo htmlspecialchars($entry['username']); ?></span>
                                <button type="button" class="webdav-copy-btn" data-copy-value="<?php echo htmlspecialchars($entry['username'], ENT_QUOTES, 'UTF-8'); ?>" data-copy-label="用户名" aria-label="复制用户名"><i class="fa fa-copy" aria-hidden="true"></i><span>复制</span></button>
                            </div>
                        </div>
                    </div>

                    <div class="webdav-account-foot">
                        <span class="webdav-created"><i class="fa fa-clock-o" aria-hidden="true"></i> 创建于 <?php echo htmlspecialchars($entry['created_at']); ?></span>
                        <div class="webdav-actions">
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                                <input type="hidden" name="id" value="<?php echo intval($entry['id']); ?>">
                                <input type="hidden" name="action" value="rotate">
                                <button type="submit" class="webdav-btn webdav-btn-secondary"><i class="fa fa-refresh" aria-hidden="true"></i><span>重置密码</span></button>
                            </form>
                            <form method="post">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                                <input type="hidden" name="id" value="<?php echo intval($entry['id']); ?>">
                                <input type="hidden" name="action" value="toggle">
                                <button type="submit" class="webdav-btn <?php echo $isEnabled ? 'webdav-btn-secondary' : 'webdav-btn-enable'; ?>"><i class="fa <?php echo $isEnabled ? 'fa-pause-circle-o' : 'fa-play-circle-o'; ?>" aria-hidden="true"></i><span><?php echo $isEnabled ? '停用连接' : '启用连接'; ?></span></button>
                            </form>
                            <form method="post" class="webdav-action-delete" onsubmit="return confirm('移除此 WebDAV 连接？目录中的文件不会删除。')">
                                <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf); ?>">
                                <input type="hidden" name="id" value="<?php echo intval($entry['id']); ?>">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="webdav-btn webdav-btn-danger"><i class="fa fa-trash-o" aria-hidden="true"></i><span>移除连接</span></button>
                            </form>
                        </div>
                    </div>
                </div>
            </details>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <p class="webdav-footnote">
        <i class="fa fa-shield" aria-hidden="true"></i>
        <span>请通过 HTTPS 连接以确保账号安全。Nginx 站点需按项目根目录的 webdav_nginx.conf.example 配置重写规则。</span>
    </p>
</main>
<div class="webdav-toast" id="webdavToast" role="status" aria-live="polite"></div>
<script>
(function () {
    var toastTimer = null;
    var toastEl = document.getElementById('webdavToast');

    function showToast(message, isError) {
        if (!toastEl) {
            return;
        }
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', Boolean(isError));
        toastEl.classList.add('is-visible');
        if (toastTimer) {
            window.clearTimeout(toastTimer);
        }
        toastTimer = window.setTimeout(function () {
            toastEl.classList.remove('is-visible');
        }, 2000);
    }

    function fallbackCopy(text) {
        var textarea = document.createElement('textarea');
        var active = document.activeElement;
        var succeeded = false;
        textarea.value = text;
        textarea.setAttribute('readonly', '');
        textarea.style.position = 'fixed';
        textarea.style.top = '-9999px';
        textarea.style.left = '-9999px';
        textarea.style.opacity = '0';
        textarea.style.fontSize = '16px';
        document.body.appendChild(textarea);
        try {
            textarea.focus();
            textarea.select();
            textarea.setSelectionRange(0, text.length);
            succeeded = document.execCommand('copy');
        } catch (err) {
            succeeded = false;
        } finally {
            document.body.removeChild(textarea);
            if (active && typeof active.focus === 'function') {
                try {
                    active.focus();
                } catch (focusErr) {
                }
            }
        }
        return succeeded;
    }

    function clipboardWriteWithTimeout(text) {
        if (!(navigator.clipboard && window.isSecureContext && typeof navigator.clipboard.writeText === 'function')) {
            return Promise.resolve(false);
        }
        return new Promise(function (resolve) {
            var settled = false;
            var timer = window.setTimeout(function () {
                if (!settled) {
                    settled = true;
                    resolve(false);
                }
            }, 400);
            try {
                navigator.clipboard.writeText(text).then(function () {
                    if (!settled) {
                        settled = true;
                        window.clearTimeout(timer);
                        resolve(true);
                    }
                }, function () {
                    if (!settled) {
                        settled = true;
                        window.clearTimeout(timer);
                        resolve(false);
                    }
                });
            } catch (err) {
                if (!settled) {
                    settled = true;
                    window.clearTimeout(timer);
                    resolve(false);
                }
            }
        });
    }

    function copyText(text) {
        if (window.location && window.location.protocol === 'https:') {
            return clipboardWriteWithTimeout(text).then(function (ok) {
                return ok ? true : fallbackCopy(text);
            });
        }
        if (fallbackCopy(text)) {
            return Promise.resolve(true);
        }
        return clipboardWriteWithTimeout(text);
    }

    function setButtonState(btn, ok, label) {
        var icon = btn.querySelector('i');
        var textSpan = btn.querySelector('span');
        if (!btn.dataset.origLabel && textSpan) {
            btn.dataset.origLabel = textSpan.textContent;
        }
        if (!btn.dataset.origIcon && icon) {
            btn.dataset.origIcon = icon.className;
        }
        if (btn._copyTimer) {
            window.clearTimeout(btn._copyTimer);
        }
        btn.classList.remove('is-copied', 'is-error');
        if (ok) {
            btn.classList.add('is-copied');
            if (icon) {
                icon.className = 'fa fa-check';
            }
            if (textSpan) {
                textSpan.textContent = '已复制';
            }
            showToast((label ? label : '内容') + '已复制', false);
        } else {
            btn.classList.add('is-error');
            if (icon) {
                icon.className = 'fa fa-exclamation-circle';
            }
            if (textSpan) {
                textSpan.textContent = '请手动复制';
            }
            showToast('自动复制失败，请手动选中文本复制', true);
        }
        btn._copyTimer = window.setTimeout(function () {
            btn.classList.remove('is-copied', 'is-error');
            if (icon && btn.dataset.origIcon) {
                icon.className = btn.dataset.origIcon;
            }
            if (textSpan && btn.dataset.origLabel) {
                textSpan.textContent = btn.dataset.origLabel;
            }
        }, 1800);
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest ? event.target.closest('.webdav-copy-btn') : null;
        if (!btn) {
            return;
        }
        event.preventDefault();
        var value = btn.getAttribute('data-copy-value');
        if (value === null) {
            return;
        }
        var label = btn.getAttribute('data-copy-label') || '';
        try {
            copyText(value).then(function (ok) {
                setButtonState(btn, Boolean(ok), label);
            }, function () {
                setButtonState(btn, false, label);
            });
        } catch (err) {
            setButtonState(btn, false, label);
        }
    });
})();
</script>
<?php include SYSTEM_ROOT . 'footer.php'; ?>
