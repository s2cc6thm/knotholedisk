<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Actions;

use Throwable;
use KnotholeDisk\Api\ApiInput;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Api\DriveActionDispatcher;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;

final class DriveActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch($this->ctx->request->queryString('act'));
    }

    public function dispatch(string $action): Response
    {
        $input = ApiInput::fromArray(array_merge($this->ctx->request->query, $this->ctx->request->post));
        try {
            $dispatcher = new DriveActionDispatcher(
                $this->ctx->db,
                $this->ctx->stor,
                $this->ctx->conf,
                $this->ctx->clientIp(),
                $this->ctx->isLoggedIn(),
                $this->ctx->uid(),
                $this->ctx->auth->userRow(),
                $this->ctx->session,
                $this->ctx->siteUrl()
            );
            return Response::json($dispatcher->dispatch($action, $input));
        } catch (CloudApiException $e) {
            return Response::jsonError($e->getMessage(), intval($e->getCode()) ?: ApiCode::ERROR->value);
        } catch (Throwable $e) {
            Logger::error('Drive action failed: ' . $e->getMessage());
            return Response::jsonError('服务器内部错误，请稍后重试', ApiCode::INTERNAL_ERROR->value);
        }
    }
}
