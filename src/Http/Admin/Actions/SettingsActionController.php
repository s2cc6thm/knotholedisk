<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin\Actions;

use InvalidArgumentException;
use KnotholeDisk\Admin\Input\AdminSettingsInput;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;

final class SettingsActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch('');
    }

    public function dispatch(string $action): Response
    {
        if ($action !== 'set') {
            return Response::jsonError('No Act', -4);
        }
        if (!$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('CSRF TOKEN ERROR');
        }
        $service = $this->ctx->services()->admin()->settingsAdmin();
        try {
            $service->saveAll(AdminSettingsInput::fromRequest($this->ctx->request));
        } catch (InvalidArgumentException $e) {
            return Response::jsonError($e->getMessage());
        }
        return Response::jsonSuccess([], 'succ');
    }
}
