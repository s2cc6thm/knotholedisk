<?php
$nosession = true;
$nosecu = true;
include __DIR__.'/includes/common.php';
$token = (string)($_GET['token'] ?? '');
$expected = (string)($conf['recycle_cron_token'] ?? '');
if ($expected === '' || !hash_equals($expected, $token)) { http_response_code(403); exit("Forbidden\n"); }
$rows = $DB->getAll("SELECT * FROM pre_file WHERE lifecycle_status='deleted' AND purge_after IS NOT NULL AND purge_after<=NOW() ORDER BY purge_after ASC LIMIT 200");
$purged = 0; $physical = 0;
foreach ($rows as $file) {
    if ($DB->exec("DELETE FROM pre_file WHERE id=:id AND lifecycle_status='deleted'", [':id'=>intval($file['id'])]) === false) continue;
    $purged++;
    if (blob_delete_physical_if_unreferenced($file['hash'])) $physical++;

    business_log_event('file', intval($file['id']), 'file.purged_by_cron', ['hash'=>$file['hash'],'size'=>intval($file['size'])], 'cron', 0);
}
header('Content-Type: text/plain; charset=UTF-8');
echo 'ok purged='.$purged.' physical_deleted='.$physical."\n";