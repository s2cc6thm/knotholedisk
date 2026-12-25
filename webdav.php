<?php
$nosession = true;
include 'includes/common.php';

function webdav_fail($status, $message = '') {
    http_response_code($status);
    if ($message !== '') {
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit;
}

function webdav_request_path() {
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdav.php'), '/\\');
    $prefix = $base . '/webdav';
    if ($uriPath === $prefix || strpos($uriPath, $prefix . '/') === 0) $uriPath = substr($uriPath, strlen($prefix));
    elseif (strpos($uriPath, $base . '/webdav.php') === 0) $uriPath = substr($uriPath, strlen($base . '/webdav.php'));
    $parts = [];
    foreach (explode('/', trim($uriPath, '/')) as $part) {
        if ($part === '') continue;
        $part = rawurldecode($part);
        if ($part === '.' || $part === '..' || preg_match('/[\x00-\x1f\\\\\/]/u', $part)) webdav_fail(400, 'Invalid path');
        $parts[] = $part;
    }
    return $parts;
}

function webdav_account() {
    global $DB, $clientip;
    $username = $_SERVER['PHP_AUTH_USER'] ?? '';
    $password = $_SERVER['PHP_AUTH_PW'] ?? '';
    if ($username === '' && !empty($_SERVER['HTTP_AUTHORIZATION']) && stripos($_SERVER['HTTP_AUTHORIZATION'], 'Basic ') === 0) {
        $decoded = base64_decode(substr($_SERVER['HTTP_AUTHORIZATION'], 6), true);
        if ($decoded !== false && strpos($decoded, ':') !== false) list($username, $password) = explode(':', $decoded, 2);
    }
    if ($username !== '' && !\lib\LoginRateLimiter::isAllowed('webdav', (string) $clientip, 30, 900)) {
        header('WWW-Authenticate: Basic realm="WebDAV", charset="UTF-8"');
        webdav_fail(429, 'Too many authentication attempts');
    }
    $account = $username === '' ? false : $DB->getRow('SELECT * FROM pre_webdav_account WHERE username=:username AND enabled=1 LIMIT 1', [':username'=>$username]);
    if ($account && password_verify($password, $account['password_hash'])) {
        \lib\LoginRateLimiter::reset('webdav', (string) $clientip, 30, 900);
        return $account;
    }
    if ($username !== '') {
        \lib\LoginRateLimiter::recordFailure('webdav', (string) $clientip, 30, 900);
    }
    header('WWW-Authenticate: Basic realm="WebDAV", charset="UTF-8"');
    webdav_fail(401);
}

function webdav_resolve($account, $parts) {
    global $DB;
    $parentId = intval($account['root_folder_id']);
    $folder = $parentId > 0 ? $DB->getRow('SELECT * FROM pre_folder WHERE folder_id=:id AND uid=:uid', [':id'=>$parentId, ':uid'=>$account['uid']]) : ['folder_id'=>0,'parent_id'=>0,'name'=>''];
    if (!$folder) return false;
    if (!$parts) return ['kind'=>'folder','row'=>$folder];
    foreach ($parts as $index => $name) {
        $nextFolder = $DB->getRow('SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:parent AND name=:name LIMIT 1', [':uid'=>$account['uid'], ':parent'=>$parentId, ':name'=>$name]);
        if ($nextFolder) {
            $folder = $nextFolder;
            $parentId = intval($folder['folder_id']);
            if ($index === count($parts) - 1) return ['kind'=>'folder','row'=>$folder];
            continue;
        }
        if ($index !== count($parts) - 1) return false;
        $file = $DB->getRow('SELECT * FROM pre_file WHERE uid=:uid AND folder_id=:parent AND name=:name AND block=0 LIMIT 1', [':uid'=>$account['uid'], ':parent'=>$parentId, ':name'=>$name]);
        return $file ? ['kind'=>'file','row'=>$file] : false;
    }
    return ['kind'=>'folder','row'=>$folder];
}

function webdav_href($parts, $collection = false) {
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdav.php'), '/\\') . '/webdav/';
    $href = $base . implode('/', array_map('rawurlencode', $parts));
    return $collection ? rtrim($href, '/') . '/' : $href;
}

function webdav_prop_response($href, $kind, $row) {
    $modified = $kind === 'folder' ? ($row['updated_at'] ?? $row['created_at'] ?? date('Y-m-d H:i:s')) : ($row['lasttime'] ?: $row['addtime']);
    $etag = $kind === 'file' ? htmlspecialchars('"' . $row['hash'] . '"', ENT_XML1, 'UTF-8') : '';
    $length = $kind === 'file' ? '<d:getcontentlength>' . intval($row['size']) . '</d:getcontentlength>' : '';
    $type = $kind === 'file' ? '<d:getcontenttype>' . htmlspecialchars(minetype($row['type']), ENT_XML1, 'UTF-8') . '</d:getcontenttype>' : '';
    $resourceType = $kind === 'folder' ? '<d:resourcetype><d:collection/></d:resourcetype>' : '<d:resourcetype/>';
    return '<d:response><d:href>' . htmlspecialchars($href, ENT_XML1, 'UTF-8') . '</d:href><d:propstat><d:prop>' . $resourceType . $length . $type . '<d:getlastmodified>' . gmdate('D, d M Y H:i:s', strtotime($modified)) . ' GMT</d:getlastmodified>' . ($etag ? '<d:getetag>' . $etag . '</d:getetag>' : '') . '</d:prop><d:status>HTTP/1.1 200 OK</d:status></d:propstat></d:response>';
}

function webdav_file_delete($file) {
    global $DB, $stor;
    $DB->exec('DELETE FROM pre_file WHERE id=:id AND uid=:uid', [':id'=>$file['id'], ':uid'=>$file['uid']]);
    $DB->exec('UPDATE pre_user SET storage_used=GREATEST(0,storage_used-:size) WHERE uid=:uid', [':size'=>$file['size'], ':uid'=>$file['uid']]);
    if (intval($DB->getColumn('SELECT COUNT(*) FROM pre_file WHERE hash=:hash', [':hash'=>$file['hash']])) === 0 && $stor->exists($file['hash'])) $stor->delete($file['hash']);
}

function webdav_delete_folder($uid, $folderId) {
    global $DB;
    $children = $DB->getAll('SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:parent', [':uid'=>$uid, ':parent'=>$folderId]) ?: [];
    foreach ($children as $child) webdav_delete_folder($uid, intval($child['folder_id']));
    $files = $DB->getAll('SELECT * FROM pre_file WHERE uid=:uid AND folder_id=:folder', [':uid'=>$uid, ':folder'=>$folderId]) ?: [];
    foreach ($files as $file) webdav_file_delete($file);
    $DB->exec('DELETE FROM pre_folder WHERE uid=:uid AND folder_id=:id', [':uid'=>$uid, ':id'=>$folderId]);
}

function webdav_put($account, $parts) {
    global $DB, $stor, $clientip;
    if (!$parts) webdav_fail(405);
    $name = array_pop($parts);
    if (preg_match('/[\\/:*?"<>|]/u', $name)) webdav_fail(400, 'Invalid file name');
    $parent = webdav_resolve($account, $parts);
    if (!$parent || $parent['kind'] !== 'folder') webdav_fail(409);
    $folderId = intval($parent['row']['folder_id']);
    $maxBytes = 1024 * 1024 * 1024;
    $declared = intval($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($declared > $maxBytes) webdav_fail(413);
    $tmp = tempnam(sys_get_temp_dir(), 'dav_');
    $input = fopen('php://input', 'rb');
    $output = fopen($tmp, 'wb');
    $size = 0;
    while (!feof($input)) {
        $chunk = fread($input, 1048576);
        $size += strlen($chunk);
        if ($size > $maxBytes) {
            fclose($input);
            fclose($output);
            unlink($tmp);
            webdav_fail(413);
        }
        fwrite($output, $chunk);
    }
    fclose($input);
    fclose($output);
    $old = $DB->getRow('SELECT * FROM pre_file WHERE uid=:uid AND folder_id=:folder AND name=:name LIMIT 1', [':uid'=>$account['uid'], ':folder'=>$folderId, ':name'=>$name]);
    $hash = md5_file($tmp);
    $oldSize = $old ? intval($old['size']) : 0;
    $user = $DB->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid'=>$account['uid']]);
    $limit = get_user_storage_limit_bytes($user);
    if ($limit > 0 && intval($user['storage_used']) + $size - $oldSize > $limit) { unlink($tmp); webdav_fail(507); }
    $type = get_file_ext($name);
    if (!$stor->exists($hash) && !$stor->savefile($hash, $tmp, $_SERVER['CONTENT_TYPE'] ?? minetype($type))) { unlink($tmp); webdav_fail(500); }
    unlink($tmp);
    if ($old) {
        $DB->exec('UPDATE pre_file SET type=:type,size=:size,hash=:hash,addtime=NOW(),lasttime=NOW(),ip=:ip WHERE id=:id AND uid=:uid', [':type'=>$type, ':size'=>$size, ':hash'=>$hash, ':ip'=>$clientip, ':id'=>$old['id'], ':uid'=>$account['uid']]);
        $DB->exec('UPDATE pre_user SET storage_used=GREATEST(0,storage_used+:delta) WHERE uid=:uid', [':delta'=>$size-$oldSize, ':uid'=>$account['uid']]);
        if ($old['hash'] !== $hash && intval($DB->getColumn('SELECT COUNT(*) FROM pre_file WHERE hash=:hash', [':hash'=>$old['hash']])) === 1 && $stor->exists($old['hash'])) $stor->delete($old['hash']);
        if ($size > $oldSize) check_and_send_quota_alert(intval($account['uid']), 'storage');
        http_response_code(204);
    } else {
        $DB->exec('INSERT INTO pre_file (name,type,size,hash,addtime,ip,hide,pwd,uid,folder_id,direct_share_enabled,normal_share_enabled) VALUES (:name,:type,:size,:hash,NOW(),:ip,0,NULL,:uid,:folder,0,0)', [':name'=>$name, ':type'=>$type, ':size'=>$size, ':hash'=>$hash, ':ip'=>$clientip, ':uid'=>$account['uid'], ':folder'=>$folderId]);
        $DB->exec('UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid', [':size'=>$size, ':uid'=>$account['uid']]);
        check_and_send_quota_alert(intval($account['uid']), 'storage');
        http_response_code(201);
    }
}

header('DAV: 1');
header('MS-Author-Via: DAV');
header('Allow: OPTIONS, PROPFIND, GET, HEAD, PUT, MKCOL, DELETE, MOVE');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($method === 'OPTIONS') { header('Allow: OPTIONS, PROPFIND, GET, HEAD, PUT, MKCOL, DELETE, MOVE'); header('Content-Length: 0'); exit; }
$account = webdav_account();
$parts = webdav_request_path();
$target = webdav_resolve($account, $parts);
if ($method === 'PROPFIND') {
    if (!$target) webdav_fail(404);
    $xml = '<?xml version="1.0" encoding="utf-8"?><d:multistatus xmlns:d="DAV:">';
    $xml .= webdav_prop_response(webdav_href($parts, $target['kind'] === 'folder'), $target['kind'], $target['row']);
    $depth = strtolower($_SERVER['HTTP_DEPTH'] ?? '1');
    if ($target['kind'] === 'folder' && $depth !== '0') {
        $folderId = intval($target['row']['folder_id']);
        $folders = $DB->getAll('SELECT * FROM pre_folder WHERE uid=:uid AND parent_id=:parent ORDER BY name ASC', [':uid'=>$account['uid'], ':parent'=>$folderId]) ?: [];
        foreach ($folders as $folder) $xml .= webdav_prop_response(webdav_href(array_merge($parts, [$folder['name']]), true), 'folder', $folder);
        $files = $DB->getAll('SELECT * FROM pre_file WHERE uid=:uid AND folder_id=:folder AND block=0 ORDER BY name ASC', [':uid'=>$account['uid'], ':folder'=>$folderId]) ?: [];
        foreach ($files as $file) $xml .= webdav_prop_response(webdav_href(array_merge($parts, [$file['name']]), false), 'file', $file);
    }
    header('Content-Type: application/xml; charset=utf-8');
    http_response_code(207);
    echo $xml . '</d:multistatus>';
    exit;
}
if ($method === 'GET' || $method === 'HEAD') {
    if (!$target) webdav_fail(404);
    if ($target['kind'] === 'folder') { header('Content-Type: httpd/unix-directory'); exit; }
    header('Content-Type: ' . minetype($target['row']['type']));
    header('Content-Length: ' . intval($target['row']['size']));
    header('ETag: "' . $target['row']['hash'] . '"');
    if ($method === 'GET') {
        $DB->exec('UPDATE pre_file SET count=count+1,lasttime=NOW() WHERE id=:id', [':id'=>$target['row']['id']]);
        $stor->downfile($target['row']['hash']);
    }
    exit;
}
if ($method === 'PUT') webdav_put($account, $parts);
elseif ($method === 'MKCOL') {
    if (!$parts) webdav_fail(405);
    $name = array_pop($parts);
    if (preg_match('/[\\/:*?"<>|]/u', $name)) webdav_fail(400);
    $parent = webdav_resolve($account, $parts);
    if (!$parent || $parent['kind'] !== 'folder') webdav_fail(409);
    $parentId = intval($parent['row']['folder_id']);
    if ($DB->getRow('SELECT folder_id FROM pre_folder WHERE uid=:uid AND parent_id=:parent AND name=:name', [':uid'=>$account['uid'], ':parent'=>$parentId, ':name'=>$name]) || $DB->getRow('SELECT id FROM pre_file WHERE uid=:uid AND folder_id=:parent AND name=:name', [':uid'=>$account['uid'], ':parent'=>$parentId, ':name'=>$name])) webdav_fail(405);
    $DB->exec('INSERT INTO pre_folder (uid,parent_id,name,created_at,updated_at) VALUES (:uid,:parent,:name,NOW(),NOW())', [':uid'=>$account['uid'], ':parent'=>$parentId, ':name'=>$name]);
    http_response_code(201);
} elseif ($method === 'DELETE') {
    if (!$target || !$parts) webdav_fail(404);
    if ($target['kind'] === 'file') webdav_file_delete($target['row']);
    else webdav_delete_folder(intval($account['uid']), intval($target['row']['folder_id']));
    http_response_code(204);
} elseif ($method === 'MOVE' || $method === 'COPY') {
    if (!$target || !$parts || empty($_SERVER['HTTP_DESTINATION'])) webdav_fail(400);
    $destinationUrl = parse_url($_SERVER['HTTP_DESTINATION']);
    $destinationHost = strtolower($destinationUrl['host'] ?? ($_SERVER['HTTP_HOST'] ?? ''));
    if ($destinationHost !== strtolower($_SERVER['HTTP_HOST'] ?? '')) webdav_fail(502);
    $destinationPath = $destinationUrl['path'] ?? '';
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/webdav.php'), '/\\');
    $destinationPrefix = $base . '/webdav/';
    if (strpos($destinationPath, $destinationPrefix) !== 0) webdav_fail(502);
    $destinationParts = array_values(array_filter(array_map('rawurldecode', explode('/', trim(substr($destinationPath, strlen($destinationPrefix)), '/'))), 'strlen'));
    foreach ($destinationParts as $part) if ($part === '.' || $part === '..' || preg_match('/[\x00-\x1f\\\\\/]/u', $part)) webdav_fail(400);
    if (!$destinationParts) webdav_fail(409);
    $destinationName = array_pop($destinationParts);
    if ($destinationParts === $parts && $destinationName === end($parts)) { http_response_code(204); exit; }
    if ($method === 'COPY' && $target['kind'] !== 'file') webdav_fail(501);
    $destinationParent = webdav_resolve($account, $destinationParts);
    if (!$destinationParent || $destinationParent['kind'] !== 'folder') webdav_fail(409);
    $destinationFolderId = intval($destinationParent['row']['folder_id']);
    if ($method === 'MOVE' && $target['kind'] === 'folder') {
        $folderId = intval($target['row']['folder_id']);
        $parentId = $destinationFolderId;
        while ($parentId > 0) {
            if ($parentId === $folderId) webdav_fail(409);
            $parent = $DB->getRow('SELECT parent_id FROM pre_folder WHERE uid=:uid AND folder_id=:id', [':uid'=>$account['uid'], ':id'=>$parentId]);
            if (!$parent) webdav_fail(409);
            $parentId = intval($parent['parent_id']);
        }
    }
    $existing = webdav_resolve($account, array_merge($destinationParts, [$destinationName]));
    if ($existing && strtoupper($_SERVER['HTTP_OVERWRITE'] ?? 'T') !== 'T') webdav_fail(412);
    if ($existing && $existing['kind'] === 'file') webdav_file_delete($existing['row']);
    if ($existing && $existing['kind'] === 'folder') webdav_delete_folder(intval($account['uid']), intval($existing['row']['folder_id']));
    if ($method === 'COPY') {
        $file = $target['row'];
        $copyUser = $DB->getRow('SELECT * FROM pre_user WHERE uid=:uid LIMIT 1', [':uid'=>$account['uid']]);
        $copyLimit = get_user_storage_limit_bytes($copyUser);
        if ($copyLimit > 0 && intval($copyUser['storage_used']) + intval($file['size']) > $copyLimit) webdav_fail(507);
        $DB->exec('INSERT INTO pre_file (name,type,size,hash,addtime,ip,hide,pwd,uid,folder_id,direct_share_enabled,normal_share_enabled) VALUES (:name,:type,:size,:hash,NOW(),:ip,:hide,:pwd,:uid,:folder,0,0)', [':name'=>$destinationName, ':type'=>$file['type'], ':size'=>$file['size'], ':hash'=>$file['hash'], ':ip'=>$clientip, ':hide'=>$file['hide'], ':pwd'=>$file['pwd'], ':uid'=>$account['uid'], ':folder'=>$destinationFolderId]);
        $DB->exec('UPDATE pre_user SET storage_used=storage_used+:size WHERE uid=:uid', [':size'=>$file['size'], ':uid'=>$account['uid']]);
        check_and_send_quota_alert(intval($account['uid']), 'storage');
    } elseif ($target['kind'] === 'file') {
        $DB->exec('UPDATE pre_file SET name=:name,folder_id=:folder WHERE id=:id AND uid=:uid', [':name'=>$destinationName, ':folder'=>$destinationFolderId, ':id'=>$target['row']['id'], ':uid'=>$account['uid']]);
    } else {
        $folderId = intval($target['row']['folder_id']);
        $DB->exec('UPDATE pre_folder SET name=:name,parent_id=:parent,updated_at=NOW() WHERE folder_id=:id AND uid=:uid', [':name'=>$destinationName, ':parent'=>$destinationFolderId, ':id'=>$folderId, ':uid'=>$account['uid']]);
    }
    http_response_code($existing ? 204 : 201);
} else webdav_fail(501, 'Method not supported');
