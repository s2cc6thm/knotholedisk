<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Api;

use Throwable;
use KnotholeDisk\Api\ApiHelper;
use KnotholeDisk\Api\ApiRouter;
use KnotholeDisk\Api\CloudApiException;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;

final class ApiController extends Controller
{
    public function handle(): Response
    {
        $request = $this->ctx->request;
        $conf = $this->ctx->conf;
        $corsHeaders = ApiHelper::corsHeaders($conf, $request);
        if (!ApiHelper::corsAllowed($conf, $request)) {
            return $this->withHeaders(ApiHelper::errorResponse(ApiCode::ERROR->value, '来源域名不在白名单中'), $corsHeaders);
        }
        if ($request->method === 'OPTIONS' && $corsHeaders !== []) {
            return $this->withHeaders(Response::empty(204), $corsHeaders);
        }
        try {
            $params = ApiHelper::readParams($request);
            $action = trim((string) ($params['action'] ?? ''));
            $authHeader = $request->header('Authorization');
            if ($authHeader === '') {
                $authHeader = (string) $request->server('REDIRECT_HTTP_AUTHORIZATION', '');
            }
            $router = new ApiRouter($this->ctx->db, $conf, $this->ctx->clientIp(), $this->ctx->stor, $this->ctx->session, $this->ctx->siteUrl());
            $result = $router->dispatch($action, $params, $request->files, $authHeader);
            $response = ApiHelper::successResponse($result);
        } catch (CloudApiException $e) {
            $response = ApiHelper::errorResponse(intval($e->getCode()) ?: ApiCode::ERROR->value, $e->getMessage());
        } catch (Throwable $e) {
            Logger::error('API error: ' . $e->getMessage());
            $response = ApiHelper::errorResponse(ApiCode::INTERNAL_ERROR->value, '服务器内部错误，请稍后重试');
        }
        return $this->withHeaders($response, $corsHeaders);
    }

    private function withHeaders(Response $response, array $headers): Response
    {
        foreach ($headers as $name => $value) {
            $response->withHeader((string) $name, (string) $value);
        }
        return $response;
    }
}
