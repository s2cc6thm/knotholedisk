<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Api;

use Throwable;
use RainbowDrive\Api\ApiHelper;
use RainbowDrive\Api\ApiRouter;
use RainbowDrive\Api\CloudApiException;
use RainbowDrive\Core\ApiCode;
use RainbowDrive\Core\Logger;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;

final class ApiController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $cors = ApiHelper::applyCors($conf, $request);
        if ($cors !== null) {
            return $cors;
        }
        try {
            $params = ApiHelper::readParams($request);
            $action = trim((string) ($params['action'] ?? ''));
            $authHeader = $request->header('Authorization');
            if ($authHeader === '') {
                $authHeader = (string) $request->server('REDIRECT_HTTP_AUTHORIZATION', '');
            }
            $router = new ApiRouter($this->ctx->db, $conf, $this->ctx->clientIp(), $this->ctx->stor);
            $result = $router->dispatch($action, $params, $request->files, $authHeader);
            return ApiHelper::successResponse($result);
        } catch (CloudApiException $e) {
            return ApiHelper::errorResponse(intval($e->getCode()) ?: ApiCode::ERROR->value, $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('API error: ' . $e->getMessage());
            return ApiHelper::errorResponse(ApiCode::INTERNAL_ERROR->value, '服务器内部错误，请稍后重试');
        }
    }
}
