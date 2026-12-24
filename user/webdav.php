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
<style>
.webdav-page,
.webdav-page *,
.webdav-page *::before,
.webdav-page *::after {
    box-sizing: border-box;
}

.webdav-page {
    width: 100%;
    max-width: 1260px;
    margin: 0 auto;
    padding: 28px 24px 56px;
    color: var(--cb-text, #3e444a);
}

.webdav-header {
    background: var(--cb-surface, #ffffff);
    border: 1px solid var(--cb-border, #e4e7ed);
    border-radius: 8px;
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    padding: 24px;
    margin-bottom: 16px;
}

.webdav-header-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.webdav-back {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 13px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    font-size: 12.5px;
    font-weight: 600;
    text-decoration: none;
    transition: background 0.16s, color 0.16s;
}

.webdav-back:hover,
.webdav-back:focus {
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
    text-decoration: none;
}

.webdav-header-chips {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.webdav-stat-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 28px;
    padding: 0 11px;
    border-radius: 999px;
    background: #f1f5f9;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}

.webdav-stat-chip.is-brand {
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
}

.webdav-header-body {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}

.webdav-header-title {
    min-width: 0;
    flex: 1 1 320px;
}

.webdav-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 24px;
    padding: 0 10px;
    border-radius: 999px;
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.04em;
}

.webdav-header h1 {
    margin: 10px 0 0;
    font-size: 24px;
    font-weight: 700;
    line-height: 1.3;
    letter-spacing: -0.02em;
    color: var(--ol-text, #1b2533);
}

.webdav-header p {
    margin: 8px 0 0;
    font-size: 13.5px;
    line-height: 1.65;
    color: var(--ol-text-2, #5b6b7f);
}

.webdav-endpoint-box {
    margin-top: 16px;
    padding: 12px 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1px solid var(--ol-line, #e8edf5);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.webdav-endpoint-main {
    min-width: 0;
    flex: 1;
}

.webdav-endpoint-label {
    display: block;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--ol-text-3, #93a2b4);
    margin-bottom: 3px;
}

.webdav-endpoint-url {
    display: block;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 13px;
    font-weight: 600;
    color: var(--ol-text, #1b2533);
    word-break: break-all;
}

.webdav-alert {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 16px;
    margin-bottom: 16px;
    border-radius: 8px;
    font-size: 13.5px;
    font-weight: 500;
    line-height: 1.55;
    border: 1px solid #bae6fd;
    background: #e0f2fe;
    color: #014f77;
}

.webdav-alert.is-error {
    border-color: #f6c7c7;
    background: #fdecec;
    color: #b42318;
}

.webdav-alert i {
    flex: none;
    margin-top: 2px;
    font-size: 15px;
}

.webdav-secret {
    background: var(--cb-surface, #ffffff);
    border: 1px solid #81c2e3;
    border-left: 4px solid #0284c7;
    border-radius: 8px;
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    padding: 20px 24px;
    margin-bottom: 16px;
}

.webdav-secret-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.webdav-secret-title {
    min-width: 0;
    flex: 1 1 240px;
}

.webdav-secret-title h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: #014f77;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.webdav-secret-title p {
    margin: 6px 0 0;
    font-size: 13px;
    line-height: 1.6;
    color: var(--cb-muted, #6c757d);
}

.webdav-once-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 26px;
    padding: 0 10px;
    border-radius: 999px;
    background: var(--ol-warn-soft, #fff4e0);
    border: 1px solid #f5d89e;
    color: var(--ol-warn, #a96406);
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.webdav-secret-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.webdav-secret-item {
    min-width: 0;
    padding: 12px 14px;
    border-radius: 8px;
    background: var(--cb-light-bg, #f6f7f9);
    border: 1px solid var(--cb-border, #e4e7ed);
}

.webdav-secret-item.is-password {
    grid-column: 1 / -1;
    background: #e0f2fe;
    border-color: #81c2e3;
}

.webdav-field-label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    font-weight: 600;
    color: #5b6b7f;
    margin-bottom: 6px;
}

.webdav-copy-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-width: 0;
}

.webdav-code-value {
    min-width: 0;
    flex: 1;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-size: 13px;
    line-height: 1.5;
    color: var(--ol-text, #1b2533);
    word-break: break-all;
    user-select: all;
}

.webdav-secret-item.is-password .webdav-code-value {
    font-size: 14px;
    font-weight: 700;
    color: #014f77;
}

.webdav-card {
    background: var(--cb-surface, #ffffff);
    border: 1px solid var(--cb-border, #e4e7ed);
    border-radius: 8px;
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    margin-bottom: 16px;
    overflow: hidden;
}

.webdav-card-head {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 16px 22px;
    border-bottom: 1px solid var(--ol-line, #e8edf5);
    background: #ffffff;
}

.webdav-card-icon {
    width: 34px;
    height: 34px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
    font-size: 15px;
}

.webdav-card-head h2 {
    margin: 0;
    font-size: 15.5px;
    font-weight: 700;
    color: var(--ol-text, #1b2533);
}

.webdav-card-sub {
    margin-left: auto;
    font-size: 12px;
    color: var(--ol-text-3, #93a2b4);
}

.webdav-card-body {
    padding: 20px 22px;
}

.webdav-form {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr) auto;
    align-items: end;
    gap: 14px;
}

.webdav-input-group {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.webdav-input-group label {
    margin: 0;
    font-size: 13px;
    font-weight: 600;
    line-height: 1.4;
    color: #334155;
}

.webdav-input,
.webdav-select {
    display: block;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    height: 44px;
    padding: 0 14px;
    border: 1px solid var(--cb-border-strong, #d8dde5);
    border-radius: var(--cb-radius-sm, 6px);
    background-color: var(--cb-surface, #ffffff);
    color: var(--cb-heading, #1f2327);
    font-family: inherit;
    font-size: 14px;
    line-height: normal;
    box-shadow: none;
    transition: background-color 0.16s, border-color 0.16s, box-shadow 0.16s;
}

.webdav-select {
    padding-right: 38px;
    appearance: none;
    -webkit-appearance: none;
}

.webdav-input::placeholder {
    color: var(--cb-subtle, #8a939c);
}

.webdav-input:focus,
.webdav-select:focus {
    outline: none;
    background-color: var(--cb-surface, #ffffff);
    border-color: var(--cb-primary, #0284c7);
    box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.16);
}

.webdav-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 42px;
    padding: 0 18px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    cursor: pointer;
    text-decoration: none;
    background-image: none;
    box-shadow: none;
    transition: background-color 0.16s, border-color 0.16s, color 0.16s, transform 0.12s;
}

.webdav-btn:active {
    transform: translateY(1px);
}

.webdav-btn-primary {
    min-height: 44px;
    padding: 0 22px;
    background-color: #c0e0f1;
    color: #014f77;
    box-shadow: none;
}

.webdav-btn-primary:hover,
.webdav-btn-primary:focus {
    background-color: #9fd0ea;
    color: #013550;
}

.webdav-btn-secondary {
    min-height: 38px;
    padding: 0 14px;
    background-color: #f1f5f9;
    border-color: #e2e8f0;
    color: #334155;
}

.webdav-btn-secondary:hover,
.webdav-btn-secondary:focus {
    background-color: var(--ol-brand-soft, #e6f6f4);
    border-color: #b8e6df;
    color: var(--ol-brand-dark, #0f766e);
}

.webdav-btn-enable {
    min-height: 38px;
    padding: 0 14px;
    background-color: var(--ol-brand-soft, #e6f6f4);
    border-color: #b8e6df;
    color: var(--ol-brand-dark, #0f766e);
}

.webdav-btn-enable:hover,
.webdav-btn-enable:focus {
    background-color: #d2f0ec;
    border-color: #93dcd2;
    color: #0b5d56;
}

.webdav-btn-danger {
    min-height: 38px;
    padding: 0 14px;
    background-color: var(--ol-danger-soft, #fdecec);
    border-color: #f8d2d2;
    color: #b91c1c;
}

.webdav-btn-danger:hover,
.webdav-btn-danger:focus {
    background-color: #fadada;
    border-color: #f1b5b5;
    color: #991b1b;
}

.webdav-copy-btn {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    min-height: 36px;
    padding: 0 12px;
    border: 1px solid #d7e2ec;
    border-radius: 8px;
    background-color: #ffffff;
    color: #334155;
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    cursor: pointer;
    transition: background-color 0.16s, border-color 0.16s, color 0.16s;
}

.webdav-copy-btn:hover,
.webdav-copy-btn:focus {
    background-color: var(--ol-brand-soft, #e6f6f4);
    border-color: #99ddd4;
    color: var(--ol-brand-dark, #0f766e);
}

.webdav-copy-btn.is-primary {
    background-color: #c0e0f1;
    border-color: #c0e0f1;
    color: #014f77;
}

.webdav-copy-btn.is-primary:hover,
.webdav-copy-btn.is-primary:focus {
    background-color: #9fd0ea;
    border-color: #9fd0ea;
    color: #013550;
}

.webdav-copy-btn.is-copied {
    background-color: #e7f8ef;
    border-color: #9be0bd;
    color: #0f7a4d;
}

.webdav-copy-btn.is-error {
    background-color: #fff4e0;
    border-color: #f3d299;
    color: #a96406;
}

.webdav-list-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin: 22px 2px 12px;
}

.webdav-list-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.webdav-list-title h2 {
    margin: 0;
    font-size: 16.5px;
    font-weight: 700;
    color: var(--ol-text, #1b2533);
}

.webdav-count-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 26px;
    height: 24px;
    padding: 0 9px;
    border-radius: 999px;
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
    font-size: 12px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

.webdav-list {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
}

.webdav-account {
    min-width: 0;
    width: 100%;
    max-width: 100%;
    background: var(--cb-surface, #ffffff);
    border: 1px solid var(--cb-border, #e8edf5);
    border-radius: 14px;
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(15, 23, 42, 0.04));
    overflow: hidden;
    transition: border-color 0.16s, box-shadow 0.16s;
}

.webdav-account:hover {
    border-color: var(--cb-border-strong, #cfe0ed);
}

.webdav-account[open] {
    border-color: var(--cb-border-strong, #cfe0ed);
    box-shadow: var(--cb-shadow-md, 0 8px 22px -18px rgba(15, 23, 42, 0.35));
}

.webdav-account.is-disabled {
    background: var(--cb-light-bg, #fbfcfe);
}

.webdav-account-summary {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    list-style: none;
    cursor: pointer;
    transition: background-color 0.16s;
}

.webdav-account-summary::-webkit-details-marker {
    display: none;
}

.webdav-account-summary:hover {
    background: var(--cb-light-bg, #f8fafc);
}

.webdav-account-summary:focus-visible {
    outline: 2px solid var(--cb-primary, #0284c7);
    outline-offset: -2px;
    border-radius: 14px;
}

.webdav-account-icon {
    width: 38px;
    height: 38px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 11px;
    background: var(--cb-primary-soft, #e0f2fe);
    color: var(--cb-primary-dark, #0f766e);
    font-size: 15px;
}

.webdav-account.is-disabled .webdav-account-icon {
    background: var(--cb-light-bg, #eef2f6);
    color: var(--cb-muted, #7b8a9c);
}

.webdav-account-main {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.webdav-account-name-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    min-width: 0;
}

.webdav-account-name {
    font-size: 14.5px;
    font-weight: 700;
    line-height: 1.35;
    color: var(--cb-heading, #1b2533);
    overflow-wrap: anywhere;
}

.webdav-account-scope {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 12px;
    color: var(--cb-muted, #5b6b7f);
    word-break: break-word;
}

.webdav-account-toggle {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    border-radius: 999px;
    background: var(--cb-light-bg, #f1f5f9);
    color: var(--cb-muted, #64748b);
    font-size: 14px;
    transition: transform 0.2s ease, background-color 0.16s, color 0.16s;
}

.webdav-account[open] .webdav-account-toggle {
    transform: rotate(180deg);
    background: var(--cb-primary-soft, #e0f2fe);
    color: var(--cb-primary-dark, #0369a1);
}

.webdav-account-body {
    padding: 0 16px 16px;
}

.webdav-status {
    flex: none;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 26px;
    padding: 0 11px;
    border-radius: 999px;
    background: #e7f8ef;
    color: #0f7a4d;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
}

.webdav-status::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #10b981;
}

.webdav-status.off {
    background: #f1f5f9;
    color: #64748b;
}

.webdav-status.off::before {
    background: #94a3b8;
}

.webdav-kv-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}

.webdav-kv {
    min-width: 0;
    padding: 10px 12px;
    border-radius: 10px;
    background: var(--cb-light-bg, #f8fafc);
    border: 1px solid var(--cb-border, #edf2f7);
}

.webdav-kv-label {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 7px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--cb-muted, #738499);
}

.webdav-kv-label i {
    color: var(--cb-primary, #0284c7);
}

.webdav-kv .webdav-copy-row {
    gap: 8px;
}

.webdav-kv .webdav-code-value {
    font-size: 12.5px;
}

.webdav-kv .webdav-copy-btn {
    min-height: 32px;
    padding: 0 10px;
    font-size: 12px;
}

.webdav-account-foot {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px 14px;
    margin-top: 12px;
}

.webdav-created {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: var(--cb-muted, #738499);
    font-variant-numeric: tabular-nums;
}

.webdav-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin: 0;
    padding: 0;
    border: 0;
}

.webdav-actions form {
    margin: 0;
    min-width: 0;
}

.webdav-actions .webdav-btn {
    min-height: 34px;
    padding: 0 12px;
    border-radius: 9px;
    font-size: 12.5px;
}

.webdav-action-delete {
    margin-left: 0;
}

.webdav-empty {
    background: var(--ol-surface, #ffffff);
    border: 1px dashed #cbd7e6;
    border-radius: 16px;
    padding: 46px 22px;
    text-align: center;
}

.webdav-empty-icon {
    width: 56px;
    height: 56px;
    margin: 0 auto 14px;
    border-radius: 16px;
    background: var(--ol-brand-soft, #e6f6f4);
    color: var(--ol-brand-dark, #0f766e);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.webdav-empty h3 {
    margin: 0 0 8px;
    font-size: 16px;
    font-weight: 700;
    color: var(--ol-text, #1b2533);
}

.webdav-empty p {
    max-width: 460px;
    margin: 0 auto 18px;
    font-size: 13.5px;
    line-height: 1.7;
    color: var(--ol-text-2, #5b6b7f);
}

.webdav-footnote {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    margin: 18px 2px 0;
    padding: 12px 14px;
    border-radius: 12px;
    background: #eef4f8;
    color: #5b6b7f;
    font-size: 12.5px;
    line-height: 1.65;
}

.webdav-footnote i {
    flex: none;
    margin-top: 3px;
    color: var(--ol-brand-dark, #0f766e);
}

.webdav-toast {
    position: fixed;
    left: 50%;
    bottom: 24px;
    transform: translate(-50%, 14px);
    z-index: 1200;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    max-width: calc(100vw - 28px);
    padding: 10px 16px;
    border-radius: 999px;
    background: #1b2533;
    color: #ffffff;
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 12px 30px rgba(15, 23, 42, 0.25);
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.18s ease, transform 0.18s ease;
}

.webdav-toast.is-visible {
    opacity: 1;
    transform: translate(-50%, 0);
}

.webdav-toast.is-error {
    background: #92400e;
}

@media (max-width: 768px) {
    .webdav-page {
        padding-bottom: 32px;
    }

    .webdav-header,
    .webdav-secret {
        padding: 16px;
        border-radius: 14px;
    }

    .webdav-account-summary {
        padding: 12px 14px;
    }

    .webdav-account-body {
        padding: 0 14px 14px;
    }

    .webdav-card {
        border-radius: 14px;
    }

    .webdav-card-head {
        padding: 14px 16px;
    }

    .webdav-card-body {
        padding: 16px;
    }

    .webdav-header h1 {
        font-size: 20px;
    }

    .webdav-form {
        grid-template-columns: minmax(0, 1fr);
    }

    .webdav-form .webdav-btn-primary {
        width: 100%;
    }

    .webdav-secret-grid,
    .webdav-kv-grid {
        grid-template-columns: minmax(0, 1fr);
    }

    .webdav-endpoint-box {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }

    .webdav-endpoint-box .webdav-copy-btn {
        width: 100%;
    }
}

@media (max-width: 540px) {
    .webdav-header,
    .webdav-secret,
    .webdav-card-body {
        padding: 14px;
    }

    .webdav-card-head {
        padding: 13px 14px;
    }

    .webdav-card-sub {
        display: none;
    }

    .webdav-account-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        font-size: 14px;
    }

    .webdav-copy-row {
        flex-wrap: wrap;
        gap: 8px;
    }

    .webdav-copy-row .webdav-code-value {
        flex: 1 1 130px;
        min-width: 0;
    }

    .webdav-copy-row .webdav-copy-btn {
        min-height: 36px;
        padding: 0 11px;
    }

    .webdav-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }

    .webdav-actions form {
        width: 100%;
    }

    .webdav-actions .webdav-btn {
        width: 100%;
        min-height: 40px;
        padding: 0 10px;
        font-size: 13px;
    }

    .webdav-action-delete {
        margin-left: 0;
        grid-column: 1 / -1;
    }
}
</style>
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
