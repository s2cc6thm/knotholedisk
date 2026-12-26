<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Web;

use KnotholeDisk\File\FileDelivery;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;

final class ThumbController extends Controller
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg', 'avif', 'heic', 'ico'];

    public function handle(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::empty(403);
        }
        $id = $this->ctx->request->queryInt('id');
        $row = ($this->ctx->services()->file()->files())->findActiveById($id, $this->ctx->uid());
        if ($row === null) {
            return Response::empty(404);
        }
        $ext = strtolower($row->type);
        if ($ext === '') {
            $ext = strtolower((string) pathinfo($row->name, PATHINFO_EXTENSION));
        }
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return Response::empty(415);
        }
        return FileDelivery::output(
            $row->hash,
            $ext,
            $row->size,
            $row->name,
            true,
            false,
            $this->ctx->conf,
            $this->ctx->stor,
            $this->ctx->request->header('Range')
        )->withHeader('Cache-Control', 'private, max-age=3600');
    }
}
