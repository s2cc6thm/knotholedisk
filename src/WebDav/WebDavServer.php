<?php

declare(strict_types=1);

namespace RainbowDrive\WebDav;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\BlobStorageService;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FileNameHelper;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;

final class WebDavServer
{
    private FileRepository $files;
    private FileWriteRepository $writes;
    private FolderRepository $folders;
    private FileLifecycleService $lifecycle;
    private WebDavAuthService $auth;
    private WebDavPathResolver $resolver;
    private QuotaService $quota;
    private QuotaAlertService $alerts;
    private BlobStorageService $blobs;

    public function __construct(
        private ConnectionInterface $db,
        private StorageInterface $stor,
        private array $conf,
        private string $clientIp
    ) {
        $this->files = new FileRepository($db);
        $this->writes = new FileWriteRepository($db);
        $this->folders = new FolderRepository($db);
        $this->lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
        $this->auth = new WebDavAuthService(new WebDavAccountRepository($db), $clientIp);
        $this->resolver = new WebDavPathResolver($this->files, $this->folders);
        $this->quota = new QuotaService($db, $conf);
        $this->alerts = new QuotaAlertService($db, $conf);
        $this->blobs = new BlobStorageService($db, $stor);
    }

    public function handle(): void
    {
        header('DAV: 1');
        header('MS-Author-Via: DAV');
        header('Allow: OPTIONS, PROPFIND, GET, HEAD, PUT, MKCOL, DELETE, MOVE, COPY');
        $server = $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            header('Content-Length: 0');
            exit;
        }
        $auth = $this->auth->authenticate($server);
        if (!isset($auth['account']) || !is_array($auth['account'])) {
            WebDavHttp::fail(intval($auth['status'] ?? 401), (string) ($auth['message'] ?? ''));
        }
        $account = $auth['account'];
        $parts = WebDavHttp::parseRequestPath($server);
        $target = $this->resolver->resolve(intval($account['uid']), intval($account['root_folder_id']), $parts);
        match ($method) {
            'PROPFIND' => $this->handlePropfind($server, $account, $parts, $target),
            'GET', 'HEAD' => $this->handleGetOrHead($method, $target),
            'PUT' => $this->handlePut($server, $account, $parts),
            'MKCOL' => $this->handleMkcol($account, $parts),
            'DELETE' => $this->handleDelete($account, $parts, $target),
            'MOVE', 'COPY' => $this->handleMoveOrCopy($server, $method, $account, $parts, $target),
            default => WebDavHttp::fail(501, 'Method not supported'),
        };
    }

    private function handlePropfind(array $server, array $account, array $parts, array|false $target): void
    {
        if ($target === false) {
            WebDavHttp::fail(404);
        }
        $items = [[
            'href' => WebDavHttp::buildHref($server, $parts, $target['kind'] === 'folder'),
            'kind' => $target['kind'],
            'row' => $target['row'],
        ]];
        $depth = strtolower((string) ($server['HTTP_DEPTH'] ?? '1'));
        if ($target['kind'] === 'folder' && $depth !== '0') {
            $children = $this->resolver->children(intval($account['uid']), intval($target['row']['folder_id']));
            foreach ($children['folders'] as $folder) {
                $items[] = [
                    'href' => WebDavHttp::buildHref($server, array_merge($parts, [(string) $folder['name']]), true),
                    'kind' => 'folder',
                    'row' => $folder,
                ];
            }
            foreach ($children['files'] as $file) {
                $items[] = [
                    'href' => WebDavHttp::buildHref($server, array_merge($parts, [(string) $file['name']]), false),
                    'kind' => 'file',
                    'row' => $file,
                ];
            }
        }
        header('Content-Type: application/xml; charset=utf-8');
        http_response_code(207);
        echo WebDavXml::document($items);
        exit;
    }

    private function handleGetOrHead(string $method, array|false $target): void
    {
        if ($target === false) {
            WebDavHttp::fail(404);
        }
        if ($target['kind'] === 'folder') {
            header('Content-Type: httpd/unix-directory');
            exit;
        }
        $row = $target['row'];
        header('Content-Type: ' . FileFormatter::minetype((string) $row['type']));
        header('Content-Length: ' . (int) $row['size']);
        header('ETag: "' . $row['hash'] . '"');
        if ($method === 'GET') {
            $this->writes->incrementDownload(intval($row['id']));
            $this->stor->downfile((string) $row['hash']);
        }
        exit;
    }

    private function handlePut(array $server, array $account, array $parts): void
    {
        if ($parts === []) {
            WebDavHttp::fail(405);
        }
        $name = (string) array_pop($parts);
        if (!FileNameHelper::isValidName($name)) {
            WebDavHttp::fail(400, 'Invalid file name');
        }
        $parent = $this->resolver->resolve(intval($account['uid']), intval($account['root_folder_id']), $parts);
        if ($parent === false || $parent['kind'] !== 'folder') {
            WebDavHttp::fail(409);
        }
        $declared = (int) ($server['CONTENT_LENGTH'] ?? 0);
        if ($declared > FileLimits::WEBDAV_MAX_UPLOAD_BYTES) {
            WebDavHttp::fail(413);
        }
        [$tmp, $size] = WebDavHttp::readStreamToTempFile();
        $uid = intval($account['uid']);
        $folderId = intval($parent['row']['folder_id']);
        $old = $this->files->findActiveByName($uid, $folderId, $name);
        $hash = (string) md5_file($tmp);
        $oldSize = is_array($old) ? intval($old['size']) : 0;
        $info = $this->quota->resourceInfo($uid);
        $limit = is_array($info) ? intval($info['storage_total'] ?? 0) : 0;
        $used = is_array($info) ? intval($info['storage_used'] ?? 0) : 0;
        if ($limit > 0 && $used + $size - $oldSize > $limit) {
            @unlink($tmp);
            WebDavHttp::fail(507);
        }
        $type = FileDelivery::getFileExt($name);
        $contentType = (string) ($server['CONTENT_TYPE'] ?? FileFormatter::minetype($type));
        if (!$this->stor->exists($hash) && !$this->stor->savefile($hash, $tmp, $contentType)) {
            @unlink($tmp);
            WebDavHttp::fail(500);
        }
        @unlink($tmp);
        if (is_array($old)) {
            $this->writes->updateContent(intval($old['id']), $uid, $type, $size, $hash, $this->clientIp);
            $this->quota->adjustStorageUsed($uid, $size - $oldSize);
            if ((string) $old['hash'] !== $hash) {
                $this->blobs->deleteIfUnreferenced((string) $old['hash']);
            }
            if ($size > $oldSize) {
                $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
            }
            http_response_code(204);
            return;
        }
        $this->writes->insert([
            'name' => $name,
            'type' => $type,
            'size' => $size,
            'hash' => $hash,
            'ip' => $this->clientIp,
            'hide' => 0,
            'pwd' => null,
            'uid' => $uid,
            'folder_id' => $folderId,
        ]);
        $this->quota->adjustStorageUsed($uid, $size);
        $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
        http_response_code(201);
    }

    private function handleMkcol(array $account, array $parts): void
    {
        if ($parts === []) {
            WebDavHttp::fail(405);
        }
        $name = (string) array_pop($parts);
        if (!FileNameHelper::isValidName($name)) {
            WebDavHttp::fail(400);
        }
        $parent = $this->resolver->resolve(intval($account['uid']), intval($account['root_folder_id']), $parts);
        if ($parent === false || $parent['kind'] !== 'folder') {
            WebDavHttp::fail(409);
        }
        $uid = intval($account['uid']);
        $parentId = intval($parent['row']['folder_id']);
        if (is_array($this->folders->findByName($uid, $parentId, $name)) || is_array($this->files->findActiveByName($uid, $parentId, $name))) {
            WebDavHttp::fail(405);
        }
        $this->folders->insert($uid, $parentId, $name);
        http_response_code(201);
    }

    private function handleDelete(array $account, array $parts, array|false $target): void
    {
        if ($target === false || $parts === []) {
            WebDavHttp::fail(404);
        }
        $uid = intval($account['uid']);
        if ($target['kind'] === 'file') {
            $this->lifecycle->hardDelete($target['row'], 'webdav', $uid, 'file.deleted_by_webdav');
        } else {
            $this->lifecycle->hardDeleteFolder(intval($target['row']['folder_id']), $uid, 'webdav', $uid, 'file.deleted_by_webdav');
        }
        http_response_code(204);
    }

    private function handleMoveOrCopy(array $server, string $method, array $account, array $parts, array|false $target): void
    {
        if ($target === false || $parts === [] || empty($server['HTTP_DESTINATION'])) {
            WebDavHttp::fail(400);
        }
        $destinationParts = WebDavHttp::destinationParts($server);
        $destinationName = (string) array_pop($destinationParts);
        if ($destinationParts === $parts && $destinationName === end($parts)) {
            http_response_code(204);
            exit;
        }
        if ($method === 'COPY' && $target['kind'] !== 'file') {
            WebDavHttp::fail(501);
        }
        $uid = intval($account['uid']);
        $rootId = intval($account['root_folder_id']);
        $destinationParent = $this->resolver->resolve($uid, $rootId, $destinationParts);
        if ($destinationParent === false || $destinationParent['kind'] !== 'folder') {
            WebDavHttp::fail(409);
        }
        $destinationFolderId = intval($destinationParent['row']['folder_id']);
        if ($method === 'MOVE' && $target['kind'] === 'folder' && $this->folders->isAncestor($uid, intval($target['row']['folder_id']), $destinationFolderId)) {
            WebDavHttp::fail(409);
        }
        $existing = $this->resolver->resolve($uid, $rootId, array_merge($destinationParts, [$destinationName]));
        if ($existing !== false && strtoupper((string) ($server['HTTP_OVERWRITE'] ?? 'T')) !== 'T') {
            WebDavHttp::fail(412);
        }
        if ($existing !== false) {
            if ($existing['kind'] === 'file') {
                $this->lifecycle->hardDelete($existing['row'], 'webdav', $uid, 'file.overwritten_by_webdav');
            } else {
                $this->lifecycle->hardDeleteFolder(intval($existing['row']['folder_id']), $uid, 'webdav', $uid, 'file.overwritten_by_webdav');
            }
        }
        if ($method === 'COPY') {
            $file = $target['row'];
            $info = $this->quota->resourceInfo($uid);
            $limit = is_array($info) ? intval($info['storage_total'] ?? 0) : 0;
            $used = is_array($info) ? intval($info['storage_used'] ?? 0) : 0;
            if ($limit > 0 && $used + intval($file['size']) > $limit) {
                WebDavHttp::fail(507);
            }
            $this->writes->insert([
                'name' => $destinationName,
                'type' => $file['type'],
                'size' => intval($file['size']),
                'hash' => $file['hash'],
                'ip' => $this->clientIp,
                'hide' => intval($file['hide'] ?? 0),
                'pwd' => $file['pwd'] ?? null,
                'uid' => $uid,
                'folder_id' => $destinationFolderId,
            ]);
            $this->quota->adjustStorageUsed($uid, intval($file['size']));
            $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
        } elseif ($target['kind'] === 'file') {
            $this->writes->updateFolderAndName(intval($target['row']['id']), $uid, $destinationFolderId, $destinationName);
        } else {
            $this->folders->updateMove(intval($target['row']['folder_id']), $uid, $destinationName, $destinationFolderId);
        }
        http_response_code($existing !== false ? 204 : 201);
    }
}
