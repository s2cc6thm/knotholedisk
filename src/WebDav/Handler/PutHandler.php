<?php

declare(strict_types=1);

/* WebDAV PUT 处理器：校验路径与配额，保存上传内容并更新或创建文件记录。 */

namespace RainbowDrive\WebDav\Handler;

use RainbowDrive\File\BlobStorageService;
use RainbowDrive\File\FileDelivery;
use RainbowDrive\File\FileFormatter;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileNameHelper;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\Http\Response;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaResource;
use RainbowDrive\User\QuotaService;
use RainbowDrive\WebDav\WebDavHttp;
use RainbowDrive\WebDav\WebDavPathResolver;

final class PutHandler
{
    public function __construct(
        private WebDavPathResolver $resolver,
        private FileRepository $files,
        private FileWriteRepository $writes,
        private QuotaService $quota,
        private QuotaAlertService $alerts,
        private BlobStorageService $blobs,
        private StorageInterface $stor,
        private string $clientIp
    ) {
    }

    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $account
     * @param list<string> $parts
     */
    public function handle(array $server, array $account, array $parts): Response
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
        $folderId = WebDavTargetRow::folder($parent)->folderId;
        $old = $this->files->findActiveByName($uid, $folderId, $name);
        $hash = (string) md5_file($tmp);
        $oldSize = $old !== null ? $old->size : 0;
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
        if ($old !== null) {
            $this->writes->updateContent($old->id, $uid, $type, $size, $hash, $this->clientIp);
            $this->quota->adjustStorageUsed($uid, $size - $oldSize);
            if ($old->hash !== $hash) {
                $this->blobs->deleteIfUnreferenced($old->hash);
            }
            if ($size > $oldSize) {
                $this->alerts->checkAndSendQuotaAlert($uid, QuotaResource::STORAGE);
            }
            return Response::empty(204);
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
        return Response::empty(201);
    }
}
