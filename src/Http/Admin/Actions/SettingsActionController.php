<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin\Actions;

use InvalidArgumentException;
use RainbowDrive\Admin\Input\AdminSettingsInput;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Security;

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
        if (!Security::csrfVerify()) {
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
