<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

use RainbowDrive\Core\ApiCode;
use RainbowDrive\Support\Security;

final class CloudApiUploadTicket
{
    private const TTL_SECONDS = 7200;

    public static function issue(array $payload): string
    {
        $payload['exp'] = time() + self::TTL_SECONDS;
        return Security::authcode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'ENCODE', SYS_KEY, self::TTL_SECONDS);
    }

    public static function decode(string $ticket, int $expectedUid): array
    {
        if ($ticket === '') {
            ApiHelper::fail('ticket 不能为空', ApiCode::INVALID_PARAM->value);
        }
        $raw = Security::authcode($ticket, 'DECODE', SYS_KEY);
        if ($raw === '') {
            ApiHelper::fail('ticket 无效或已过期', ApiCode::INVALID_PARAM->value);
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || (int) ($data['uid'] ?? 0) !== $expectedUid || (int) ($data['exp'] ?? 0) < time()) {
            ApiHelper::fail('ticket 无效或已过期', ApiCode::INVALID_PARAM->value);
        }
        if (preg_match('/^[a-f0-9]{32}$/i', (string) ($data['hash'] ?? '')) !== 1) {
            ApiHelper::fail('ticket 无效或已过期', ApiCode::INVALID_PARAM->value);
        }
        return $data;
    }

    public static function chunkPath(string $ticket, int $chunk): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'api_upload_' . md5($ticket) . '_' . $chunk . '.part';
    }

    public static function mergeAndVerify(string $ticket, int $chunks, int $expectedSize, string $expectedHash): string
    {
        $merged = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'api_merge_' . md5($ticket) . '.tmp';
        $out = @fopen($merged, 'wb');
        if (!$out) {
            ApiHelper::fail('文件合并失败', ApiCode::INTERNAL_ERROR->value);
        }
        for ($i = 1; $i <= $chunks; $i++) {
            $part = self::chunkPath($ticket, $i);
            $in = @fopen($part, 'rb');
            if (!$in) {
                fclose($out);
                @unlink($merged);
                ApiHelper::fail('缺少第 ' . $i . ' 个分块', ApiCode::ERROR->value);
            }
            while (!feof($in)) {
                $buf = fread($in, 1024 * 200);
                if (is_string($buf) && $buf !== '') {
                    fwrite($out, $buf);
                }
            }
            fclose($in);
            @unlink($part);
        }
        fclose($out);
        if (filesize($merged) !== $expectedSize) {
            @unlink($merged);
            ApiHelper::fail('文件大小校验失败', ApiCode::ERROR->value);
        }
        $mergedMd5 = md5_file($merged);
        if (!is_string($mergedMd5) || !hash_equals($expectedHash, $mergedMd5)) {
            @unlink($merged);
            ApiHelper::fail('文件 MD5 校验失败', ApiCode::ERROR->value);
        }
        return $merged;
    }
}
