<?php

 
function file_share_install_schema() {
    global $DB;
    try {
        $columns = $DB->getAll('SHOW COLUMNS FROM pre_file');
        $exists = [];
        foreach ((array)$columns as $column) {
            if (!empty($column['Field'])) $exists[$column['Field']] = true;
        }
        if (!isset($exists['direct_share_enabled'])) $DB->exec("ALTER TABLE pre_file ADD COLUMN direct_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启直链'");
        if (!isset($exists['normal_share_enabled'])) {
            $DB->exec("ALTER TABLE pre_file ADD COLUMN normal_share_enabled tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否开启普通分享链接'");
            $DB->exec("UPDATE pre_file SET normal_share_enabled=1 WHERE share_key IS NOT NULL AND share_key<>''");
        }
        if (!isset($exists['share_expires_at'])) $DB->exec("ALTER TABLE pre_file ADD COLUMN share_expires_at datetime DEFAULT NULL COMMENT '分享链接失效时间'");
        try { $DB->exec('CREATE INDEX idx_file_public_share ON pre_file (direct_share_enabled, normal_share_enabled, share_expires_at)'); } catch (Exception $e) {}
    } catch (Exception $e) {}
}
function file_share_is_expired($file) { return !empty($file['share_expires_at']) && strtotime($file['share_expires_at']) <= time(); }
function file_direct_share_is_enabled($file) { return !file_share_is_expired($file) && isset($file['direct_share_enabled']) && intval($file['direct_share_enabled']) === 1; }
function file_normal_share_is_enabled($file) { return !file_share_is_expired($file) && !empty($file['share_key']) && isset($file['normal_share_enabled']) && intval($file['normal_share_enabled']) === 1; }
function file_share_grant_normal_access($file) { if (!empty($file['id'])) $_SESSION['normal_share_grant_' . intval($file['id'])] = time() + 3600; }
function file_share_has_normal_grant($file) { $key = 'normal_share_grant_' . intval(isset($file['id']) ? $file['id'] : 0); return !empty($_SESSION[$key]) && intval($_SESSION[$key]) >= time(); }
function file_share_access_allowed($file, $isOwner, $channel = 'direct') { if ($isOwner) return true; if ($channel === 'normal') return file_normal_share_is_enabled($file); if (file_direct_share_is_enabled($file)) return true; return file_normal_share_is_enabled($file) && file_share_has_normal_grant($file); }
