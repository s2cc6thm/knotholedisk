<?php
 
if (!defined('IN_CRONLITE')) exit();

function blob_install_schema() {
    global $DB;
    $queries = [
        "CREATE TABLE IF NOT EXISTS pre_storage_blob (
            hash char(32) NOT NULL,
            size bigint(20) unsigned NOT NULL DEFAULT 0,
            ref_count bigint(20) unsigned NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (hash), KEY ref_count (ref_count)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='物理存储对象引用表'",
        "INSERT INTO pre_storage_blob (hash,size,ref_count,created_at,updated_at)
         SELECT hash,MAX(size),COUNT(*),NOW(),NOW() FROM pre_file GROUP BY hash
         ON DUPLICATE KEY UPDATE size=VALUES(size),ref_count=VALUES(ref_count),updated_at=NOW()",
        "DROP TRIGGER IF EXISTS pre_file_blob_after_insert",
        "CREATE TRIGGER pre_file_blob_after_insert AFTER INSERT ON pre_file FOR EACH ROW
         INSERT INTO pre_storage_blob (hash,size,ref_count,created_at,updated_at)
         VALUES (NEW.hash,NEW.size,1,NOW(),NOW())
         ON DUPLICATE KEY UPDATE size=VALUES(size),ref_count=ref_count+1,updated_at=NOW()",
        "DROP TRIGGER IF EXISTS pre_file_blob_after_delete",
        "CREATE TRIGGER pre_file_blob_after_delete AFTER DELETE ON pre_file FOR EACH ROW
         UPDATE pre_storage_blob SET ref_count=IF(ref_count>0,ref_count-1,0),updated_at=NOW() WHERE hash=OLD.hash"
    ];
    foreach ($queries as $sql) { try { $DB->exec($sql); } catch (Exception $e) {} }
}

function blob_reference_count($hash) {
    global $DB;
     
     
    return max(0, intval($DB->getColumn('SELECT COUNT(*) FROM pre_file WHERE hash=:hash', [':hash'=>(string)$hash])));
}
function blob_delete_physical_if_unreferenced($hash) {
    global $stor;
    if (blob_reference_count($hash) > 0) return false;
    if ($stor->exists($hash)) return (bool)$stor->delete($hash);
    return true;
}