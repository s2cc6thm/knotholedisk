<?php
if (!defined('IN_CRONLITE')) exit();

require_once ROOT . 'src/Api/CloudApiException.php';
require_once ROOT . 'src/Api/CloudApiDrive.php';

class_alias(\RainbowDrive\Api\CloudApiException::class, 'CloudApiException');
class_alias(\RainbowDrive\Api\CloudApiDrive::class, 'CloudApiDrive');

function cloud_api_fail(string $message, int $code = -1): void
{
    throw new CloudApiException($message, $code);
}

function cloud_api_text(array $params, string $key, string $default = ''): string
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
        return $default;
    }
    return trim((string)$params[$key]);
}

function cloud_api_int(array $params, string $key, int $default = 0): int
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key])) {
        return $default;
    }
    return intval($params[$key]);
}

function cloud_api_ids(array $params, string $key): array
{
    if (!isset($params[$key])) return [];
    $raw = $params[$key];
    if (is_string($raw)) {
        $raw = explode(',', $raw);
    }
    if (!is_array($raw)) return [];
    $ids = [];
    foreach ($raw as $value) {
        if (is_array($value) || is_object($value)) continue;
        $id = intval($value);
        if ($id > 0) $ids[$id] = $id;
    }
    return array_values($ids);
}

function cloud_api_pagination(array $params, int $defaultLimit = 20, int $maxLimit = 100): array
{
    $page = max(1, cloud_api_int($params, 'page', 1));
    $limit = cloud_api_int($params, 'limit', $defaultLimit);
    if ($limit < 1) $limit = $defaultLimit;
    if ($limit > $maxLimit) $limit = $maxLimit;
    return [$page, $limit, ($page - 1) * $limit];
}

function cloud_api_require(array $params, string $key, string $label, bool $isInt = false): void
{
    if (!array_key_exists($key, $params) || is_array($params[$key]) || is_object($params[$key]) || trim((string)$params[$key]) === '') {
        cloud_api_fail($label . '不能为空', -2);
    }
    if ($isInt && intval($params[$key]) <= 0) {
        cloud_api_fail($label . '无效', -2);
    }
}
