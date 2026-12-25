<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\WebDav\WebDavServer;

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
