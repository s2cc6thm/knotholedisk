<?php

if (!defined('IN_CRONLITE')) exit();

function webdav_install_schema() {
    global $DB;
    if ($DB->exec("CREATE TABLE IF NOT EXISTS pre_webdav_account (id int(11) unsigned NOT NULL AUTO_INCREMENT,uid int(11) unsigned NOT NULL,name varchar(80) NOT NULL,username varchar(48) NOT NULL,password_hash varchar(255) NOT NULL,root_folder_id int(11) unsigned NOT NULL DEFAULT 0,enabled tinyint(1) NOT NULL DEFAULT 1,created_at datetime NOT NULL,updated_at datetime NOT NULL,PRIMARY KEY(id),UNIQUE KEY username(username),KEY uid(uid)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4") === false) return false;
    $columns = $DB->getAll('SHOW COLUMNS FROM pre_webdav_account');
    if ($columns === false) return false;
    $columnNames = array_column($columns, 'Field');
    if (!in_array('id', $columnNames, true)) {
        if ($DB->exec('ALTER TABLE pre_webdav_account DROP PRIMARY KEY, ADD id int(11) unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, ADD KEY uid(uid)') === false) return false;
    }
    if (!in_array('name', $columnNames, true)) {
        if ($DB->exec("ALTER TABLE pre_webdav_account ADD name varchar(80) NOT NULL DEFAULT 'WebDAV' AFTER uid") === false) return false;
    }
    return true;
}
