<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

use Exception;
use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\Core\Logger;
use KnotholeDisk\Http\HttpException;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Moderation\AliyunGreen;
use KnotholeDisk\Moderation\QcloudGreen;
use KnotholeDisk\Storage\StorageFactory;
use KnotholeDisk\Storage\StorageInterface;

final class FileDelivery
{
    public static function checkImage(string $hash, string $ext, array $conf, string $siteUrl): bool
    {
        $apiUrl = !empty($conf['apiurl']) ? (string) $conf['apiurl'] : $siteUrl;
        $fileUrl = $apiUrl . 'view.php?hash=' . $hash . '.' . $ext . '&greencheck=1';
        $greenCheck = intval($conf['green_check'] ?? 0);
        if ($greenCheck === 1) {
            return self::checkImageAliyun($fileUrl, $conf);
        }
        if ($greenCheck === 2) {
            return self::checkImageQcloud($fileUrl, $conf);
        }
        return false;
    }

    public static function checkImageAliyun(string $fileUrl, array $conf): bool
    {
        $scenes = [];
        $labelPorn = [];
        $labelTerrorism = [];
        if (intval($conf['green_check_porn'] ?? 0) === 1) {
            $scenes[] = 'porn';
            $labelPorn = explode(',', (string) ($conf['green_label_porn'] ?? ''));
        }
        if (intval($conf['green_check_terrorism'] ?? 0) === 1) {
            $scenes[] = 'terrorism';
            $labelTerrorism = explode(',', (string) ($conf['green_label_terrorism'] ?? ''));
        }
        if ($scenes === []) {
            return false;
        }

        $client = new AliyunGreen(
            (string) ($conf['aliyun_ak'] ?? ''),
            (string) ($conf['aliyun_sk'] ?? ''),
            (string) ($conf['green_check_region_aliyun'] ?? '')
        );
        $task = ['dataId' => uniqid('', true), 'url' => $fileUrl];
        $request = ['tasks' => [$task], 'scenes' => $scenes];

        try {
            $response = $client->doCheck($request);
            if (is_object($response) && intval($response->code ?? 0) === 200) {
                foreach ((array) ($response->data ?? []) as $taskResult) {
                    if (intval($taskResult->code ?? 0) === 200) {
                        foreach ((array) ($taskResult->results ?? []) as $sceneResult) {
                            $scene = (string) ($sceneResult->scene ?? '');
                            $label = (string) ($sceneResult->label ?? '');
                            $suggestion = (string) ($sceneResult->suggestion ?? '');
                            if ($scene === 'porn' && (in_array($label, $labelPorn, true) || $suggestion === 'block')) {
                                return true;
                            }
                            if ($scene === 'terrorism' && (in_array($label, $labelTerrorism, true) || $suggestion === 'block')) {
                                return true;
                            }
                        }
                    } else {
                        self::writeLog('task process fail:' . ($taskResult->code ?? '') . ' ' . ($taskResult->msg ?? ''));
                    }
                }
            } elseif (is_object($response)) {
                self::writeLog('detect not success. code:' . ($response->code ?? '') . ' ' . ($response->msg ?? ''));
            }
        } catch (Exception $e) {
            Logger::error('AliyunGreen check failed: ' . $e->getMessage());
        }
        return false;
    }

    public static function checkImageQcloud(string $fileUrl, array $conf): bool
    {
        $client = new QcloudGreen(
            (string) ($conf['qcloud_green_id'] ?? ''),
            (string) ($conf['qcloud_green_key'] ?? ''),
            (string) ($conf['green_check_region_qcloud'] ?? '')
        );
        $result = $client->ImageModeration($fileUrl);
        if (isset($result['Suggestion'])) {
            return $result['Suggestion'] === 'Block';
        }
        $code = (string) ($result['Error']['Code'] ?? '');
        $msg = (string) ($result['Error']['Message'] ?? '');
        self::writeLog('detect not success.[' . $code . ']' . $msg);
        return false;
    }

    public static function writeLog(string $text): void
    {
        Logger::info($text);
    }

    public static function getFileExt(string $name): string
    {
        $ext = '';
        $parts = explode('.', $name);
        if (count($parts) > 1) {
            $ext = strtolower($parts[count($parts) - 1]);
        }
        if (strlen($ext) > 6) {
            return '';
        }
        return $ext;
    }

    public static function filePartMerge(string $hash, int $chunks, string $scopePrefix = ''): string
    {
        if (preg_match('/^[a-f0-9]{32}$/i', $hash) !== 1 || $chunks < 1) {
            throw new BusinessException('文件合并失败，参数无效');
        }
        $prefix = '';
        if ($scopePrefix !== '') {
            if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $scopePrefix) !== 1 || str_contains($scopePrefix, '..')) {
                throw new BusinessException('文件合并失败，参数无效');
            }
            $prefix = $scopePrefix . '_';
        }
        $tmpDir = sys_get_temp_dir();
        $savePathTemp = $tmpDir . '/' . $prefix . $hash . '.parttmp';
        $tempFilePre = $tmpDir . '/' . $prefix . $hash . '.part';
        if (file_exists($savePathTemp)) {
            unlink($savePathTemp);
        }
        $out = fopen($savePathTemp, 'wb');
        if ($out === false) {
            throw new BusinessException('文件合并失败，临时文件夹无写入权限');
        }
        for ($index = 1; $index <= $chunks; $index++) {
            $chunkFile = $tempFilePre . $index;
            $fpIn = @fopen($chunkFile, 'rb');
            if ($fpIn === false) {
                fclose($out);
                unlink($savePathTemp);
                throw new BusinessException('文件合并失败，第' . $index . '分块读取失败');
            }
            while (!feof($fpIn)) {
                $chunk = fread($fpIn, 1024 * 200);
                if (is_string($chunk) && $chunk !== '') {
                    fwrite($out, $chunk);
                }
            }
            fclose($fpIn);
            unlink($chunkFile);
        }
        fclose($out);
        return $savePathTemp;
    }

    public static function getFileRange(int $size, ?string $rangeHeader = null): array|false
    {
        $rangeHeader = $rangeHeader ?? (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($rangeHeader !== '' && preg_match('/^bytes=(\d+)-(\d*)$/i', $rangeHeader, $match)) {
            $start = intval($match[1]);
            $end = $match[2] !== '' ? intval($match[2]) : ($size - 1);
            if ($start < 0) {
                $start = 0;
            }
            if ($end >= $size) {
                $end = $size - 1;
            }
            if ($end < $start || $start >= $size) {
                return false;
            }
            return [$start, $end];
        }
        return false;
    }

    public static function output(
        string $hash,
        string $type,
        int $size,
        string $name,
        bool $isView,
        bool $isAdmin,
        array $conf,
        StorageInterface $stor,
        ?string $rangeHeader = null
    ): Response {
        $filename = self::contentDisposition($name);

        if (StorageFactory::isCloud($conf) && intval($conf['downfile_type'] ?? 0) === 1) {
            $redirect = $stor->getDownUrl($hash, $name, $isView ? FileFormatter::minetype($type) : null);
            if ($redirect) {
                return Response::redirect($redirect)
                    ->withHeader('Pragma', 'no-cache')
                    ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
            }
            throw HttpException::page(502, [
                'code' => 502,
                'badge' => '502',
                'tone' => 'danger',
                'icon' => 'fa-cloud',
                'title' => '获取下载地址失败',
                'message' => (string) $stor->errmsg(),
            ]);
        }

        $headers = $isAdmin
            ? ['Pragma' => 'no-cache', 'Cache-Control' => 'no-store, no-cache, must-revalidate']
            : ['Cache-Control' => 'no-cache', 'Pragma' => 'no-cache'];
        if ($isView) {
            $headers['Content-Type'] = FileFormatter::minetype($type);
            $headers['Content-Disposition'] = 'inline; ' . $filename;
        } else {
            $headers['Content-Description'] = 'File Transfer';
            $headers['Content-Type'] = 'application/force-download';
            $headers['Content-Disposition'] = 'attachment; ' . $filename;
        }

        $range = false;
        if (StorageFactory::isRangeSupported($conf)) {
            $headers['Accept-Ranges'] = 'bytes';
            $range = self::getFileRange($size, $rangeHeader);
        }

        $status = 200;
        $localRange = ($conf['storage'] ?? '') === 'local' ? [0, max(0, $size - 1)] : false;
        if (is_array($range)) {
            $status = 206;
            $headers['Content-Length'] = (string) ($range[1] - $range[0] + 1);
            $headers['Content-Range'] = 'bytes ' . $range[0] . '-' . $range[1] . '/' . $size;
            $localRange = $range;
        } else {
            $headers['Content-Length'] = (string) $size;
        }

        $writer = static function () use ($stor, $hash, $localRange): void {
            @set_time_limit(0);
            if (ob_get_level() > 0) {
                ob_clean();
            }
            $stor->downfile($hash, $localRange);
        };
        return Response::stream($writer, $status, $headers);
    }

    private static function contentDisposition(string $name): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F"\\\\]/', '', $name) ?? '';
        $clean = trim($clean);
        if ($clean === '') {
            $clean = 'download';
        }
        $ascii = preg_replace('/[^\x20-\x7E]/u', '_', $clean);
        if (!is_string($ascii) || trim($ascii, " ._\t") === '') {
            $ascii = preg_replace('/[^\x20-\x7E]/', '_', $clean) ?? 'download';
        }
        $ascii = str_replace([';', '\\', '"'], '_', $ascii);
        $ascii = trim($ascii);
        if ($ascii === '' || trim($ascii, '.') === '') {
            $ascii = 'download';
        }
        return 'filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($clean);
    }
}
