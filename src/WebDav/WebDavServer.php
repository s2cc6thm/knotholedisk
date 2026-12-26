<?php

declare(strict_types=1);

namespace KnotholeDisk\WebDav;

use KnotholeDisk\Database\ConnectionInterface;
use KnotholeDisk\File\BlobStorageService;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Storage\StorageInterface;
use KnotholeDisk\User\QuotaAlertService;
use KnotholeDisk\User\QuotaService;
use KnotholeDisk\WebDav\Handler\DeleteHandler;
use KnotholeDisk\WebDav\Handler\GetHandler;
use KnotholeDisk\WebDav\Handler\MkcolHandler;
use KnotholeDisk\WebDav\Handler\MoveCopyHandler;
use KnotholeDisk\WebDav\Handler\PropfindHandler;
use KnotholeDisk\WebDav\Handler\PutHandler;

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
