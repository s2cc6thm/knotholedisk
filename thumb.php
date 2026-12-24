<?php
$nosession = false;
include __DIR__.'/includes/common.php';
if (!$islogin2) { http_response_code(403); exit; }
$id = intval($_GET['id'] ?? 0);
$row = $DB->getRow("SELECT id,uid,hash,type,size,name FROM pre_file WHERE id=:id AND uid=:uid AND lifecycle_status='active' LIMIT 1", [':id'=>$id, ':uid'=>$uid]);
if (!$row) { http_response_code(404); exit; }
$ext = strtolower((string)$row['type']);
if ($ext === '') $ext = strtolower(pathinfo($row['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['jpg','jpeg','png','gif','webp','bmp','svg','avif','heic','ico'], true)) { http_response_code(415); exit; }
header('Cache-Control: private, max-age=3600');
file_output($row['hash'], $ext, intval($row['size']), $row['name'], true, false);