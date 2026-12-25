<?php

declare(strict_types=1);

/* WebDAV MOVE/COPY 处理器：处理目标解析、覆盖保护、配额校验与记录迁移/复制。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Http\Response;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;
use RainbowDrive\WebDav\WebDavHttp;
use RainbowDrive\WebDav\WebDavPathResolver;

final class MoveCopyHandler
{
    public function __construct(
        private WebDavPathResolver $resolver,
        private FolderRepository $folders,
        private FileWriteRepository $writes,
        private FileLifecycleService $lifecycle,
        private QuotaService $quota,
        private QuotaAlertService $alerts,
        private string $clientIp
    ) {
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $account
     * @param list<string> $parts
     * @param array{kind: string, row: \RainbowDrive\File\FileRecord|\RainbowDrive\File\FolderRecord}|false $target
     */
    public function handle(array $server, string $method, array $account, array $parts, array|false $target): Response
    {
        if ($target === false || $parts === [] || empty($server['HTTP_DESTINATION'])) {
            WebDavHttp::fail(400);
        }
        $destinationParts = WebDavHttp::destinationParts($server);
        $destinationName = (string) array_pop($destinationParts);
        if ($destinationParts === $parts && $destinationName === end($parts)) {
            return Response::empty(204);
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
        $destinationFolderId = WebDavTargetRow::folder($destinationParent)->folderId;
        if ($method === 'MOVE' && $target['kind'] === 'folder' && $this->folders->isAncestor($uid, WebDavTargetRow::folder($target)->folderId, $destinationFolderId)) {
            WebDavHttp::fail(409);
        }
        $existing = $this->resolver->resolve($uid, $rootId, array_merge($destinationParts, [$destinationName]));
        if ($existing !== false && strtoupper((string) ($server['HTTP_OVERWRITE'] ?? 'T')) !== 'T') {
            WebDavHttp::fail(412);
        }
        if ($existing !== false) {
            if ($existing['kind'] === 'file') {
                $this->lifecycle->hardDelete(WebDavTargetRow::file($existing), 'webdav', $uid, 'file.overwritten_by_webdav');
            } else {
                $this->lifecycle->hardDeleteFolder(WebDavTargetRow::folder($existing)->folderId, $uid, 'webdav', $uid, 'file.overwritten_by_webdav');
            }
        }
        if ($method === 'COPY') {
            $file = WebDavTargetRow::file($target);
            $info = $this->quota->resourceInfo($uid);
            $limit = is_array($info) ? intval($info['storage_total'] ?? 0) : 0;
            $used = is_array($info) ? intval($info['storage_used'] ?? 0) : 0;
            if ($limit > 0 && $used + $file->size > $limit) {
                WebDavHttp::fail(507);
            }
            $this->writes->insert([
                'name' => $destinationName,
                'type' => $file->type,
                'size' => $file->size,
                'hash' => $file->hash,
                'ip' => $this->clientIp,
                'hide' => $file->hide,
                'pwd' => $file->pwd,
                'uid' => $uid,
                'folder_id' => $destinationFolderId,
            ]);
            $this->quota->adjustStorageUsed($uid, $file->size);
            $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
        } elseif ($target['kind'] === 'file') {
            $this->writes->updateFolderAndName(WebDavTargetRow::file($target)->id, $uid, $destinationFolderId, $destinationName);
        } else {
            $this->folders->updateMove(WebDavTargetRow::folder($target)->folderId, $uid, $destinationName, $destinationFolderId);
        }
        return Response::empty($existing !== false ? 204 : 201);
    }
}
