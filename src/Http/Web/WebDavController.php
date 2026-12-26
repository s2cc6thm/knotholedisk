<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\WebDav\WebDavServer;

final class WebDavController extends Controller
{
    public function handle(): Response
    {
        return (new WebDavServer(
            $this->ctx->db,
            $this->ctx->stor,
            $this->ctx->conf,
            $this->ctx->clientIp()
        ))->handle($this->ctx->request->server);
    }
}
