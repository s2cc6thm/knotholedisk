<?php

declare(strict_types=1);

/* WebDAV 协议入口：负责 OPTIONS/鉴权/方法分发与统一 DAV 响应头，具体方法由 Handler 执行。 */

namespace RainbowDrive\WebDav;

use RainbowDrive\Database\ConnectionInterface;
use RainbowDrive\File\BlobStorageService;
use RainbowDrive\File\FileLifecycleService;
use RainbowDrive\File\FileRepository;
use RainbowDrive\File\FileWriteRepository;
use RainbowDrive\File\FolderRepository;
use RainbowDrive\Http\Response;
use RainbowDrive\Storage\StorageInterface;
use RainbowDrive\User\QuotaAlertService;
use RainbowDrive\User\QuotaService;
use RainbowDrive\WebDav\Handler\DeleteHandler;
use RainbowDrive\WebDav\Handler\GetHandler;
use RainbowDrive\WebDav\Handler\MkcolHandler;
use RainbowDrive\WebDav\Handler\MoveCopyHandler;
use RainbowDrive\WebDav\Handler\PropfindHandler;
use RainbowDrive\WebDav\Handler\PutHandler;

final class WebDavServer
{
    private WebDavAuthService $auth;
    private WebDavPathResolver $resolver;
    private PropfindHandler $propfind;
    private GetHandler $get;
    private PutHandler $put;
    private MkcolHandler $mkcol;
    private DeleteHandler $delete;
    private MoveCopyHandler $moveCopy;

    public function __construct(
        ConnectionInterface $db,
        StorageInterface $stor,
        array $conf,
        string $clientIp
    ) {
        $files = new FileRepository($db);
        $writes = new FileWriteRepository($db);
        $folders = new FolderRepository($db);
        $lifecycle = new FileLifecycleService($db, $stor, $conf, $clientIp);
        $quota = new QuotaService($db, $conf);
        $alerts = new QuotaAlertService($db, $conf);
        $blobs = new BlobStorageService($db, $stor);

        $this->auth = new WebDavAuthService(new WebDavAccountRepository($db), $clientIp);
        $this->resolver = new WebDavPathResolver($files, $folders);
        $this->propfind = new PropfindHandler($this->resolver);
        $this->get = new GetHandler($writes, $stor);
        $this->put = new PutHandler($this->resolver, $files, $writes, $quota, $alerts, $blobs, $stor, $clientIp);
        $this->mkcol = new MkcolHandler($this->resolver, $folders, $files);
        $this->delete = new DeleteHandler($lifecycle);
        $this->moveCopy = new MoveCopyHandler($this->resolver, $folders, $writes, $lifecycle, $quota, $alerts, $clientIp);
    }

    /**
     * @param array<string, mixed>|null $server
     */
    public function handle(?array $server = null): Response
    {
        $server = $server ?? [];
        try {
            $response = $this->dispatch($server);
        } catch (WebDavException $e) {
            $response = $e->toResponse();
        }
        return $response
            ->withHeader('DAV', '1')
            ->withHeader('MS-Author-Via', 'DAV')
            ->withHeader('Allow', 'OPTIONS, PROPFIND, GET, HEAD, PUT, MKCOL, DELETE, MOVE, COPY');
    }

    /**
     * @param array<string, mixed> $server
     */
    private function dispatch(array $server): Response
    {
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'OPTIONS') {
            return Response::empty(200, ['Content-Length' => '0']);
        }
        $auth = $this->auth->authenticate($server);
        if (!isset($auth['account']) || !is_array($auth['account'])) {
            $response = (new WebDavException(
                intval($auth['status'] ?? 401),
                (string) ($auth['message'] ?? '')
            ))->toResponse();
            if (isset($auth['realm'])) {
                $response = $response->withHeader('WWW-Authenticate', (string) $auth['realm']);
            }
            return $response;
        }
        $account = $auth['account'];
        $parts = WebDavHttp::parseRequestPath($server);
        $target = $this->resolver->resolve(intval($account['uid']), intval($account['root_folder_id']), $parts);
        return match ($method) {
            'PROPFIND' => $this->propfind->handle($server, $account, $parts, $target),
            'GET', 'HEAD' => $this->get->handle($method, $target),
            'PUT' => $this->put->handle($server, $account, $parts),
            'MKCOL' => $this->mkcol->handle($account, $parts),
            'DELETE' => $this->delete->handle($account, $parts, $target),
            'MOVE', 'COPY' => $this->moveCopy->handle($server, $method, $account, $parts, $target),
            default => WebDavHttp::fail(501, 'Method not supported'),
        };
    }
}
