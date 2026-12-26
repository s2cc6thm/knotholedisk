<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage\Driver;

use KnotholeDisk\Storage\StorageInterface;

class OssStorage implements StorageInterface
{
    private array $config;
    private string $bucket;
    private \OSS\OssClient $ossClient;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->bucket = (string) $config['bucket'];
        $this->config = $config;
        $this->ossClient = new \OSS\OssClient($config['accessKeyId'], $config['accessKeySecret'], $config['endpoint']);
    }

    public function getClient(): mixed
    {
        return $this->ossClient;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        try {
            return (bool) $this->ossClient->doesObjectExist($this->bucket, $this->filepath . $name);
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function get(string $name): string|false
    {
        try {
            return (string) $this->ossClient->getObject($this->bucket, $this->filepath . $name);
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        $options = [];
        if (is_array($range)) {
            $options['range'] = $range[0] . '-' . $range[1];
        }
        try {
            echo $this->ossClient->getObject($this->bucket, $this->filepath . $name, $options);
            return true;
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        try {
            $this->ossClient->uploadFile($this->bucket, $this->filepath . $name, $tmpfile);
            return true;
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        return $this->upload($name, $tmpfile, $contentType);
    }

    public function getinfo(string $name): array|false
    {
        try {
            $objectMeta = $this->ossClient->getObjectMeta($this->bucket, $this->filepath . $name);
            return [
                'length' => $objectMeta['content-length'],
                'content_type' => $objectMeta['content-type'],
            ];
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function delete(string $name): bool
    {
        try {
            $this->ossClient->deleteObject($this->bucket, $this->filepath . $name);
            return true;
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $url = 'https://' . $this->bucket . '.' . $this->config['endpoint'] . '/';
        $key = $this->filepath . $name;
        $expire = 3600;
        $expiration = date("Y-m-d\TH:i:s.000\Z", time() + $expire);
        $conditions = [
            ['bucket' => $this->bucket],
            ['eq', '$key', $key],
        ];
        if ($maxFileSize > 0) {
            $conditions[] = ['content-length-range', 1, $maxFileSize];
        }
        $policyParam = [
            'expiration' => $expiration,
            'conditions' => $conditions,
        ];
        $policy = base64_encode((string) json_encode($policyParam, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $signature = base64_encode(hash_hmac('sha1', $policy, (string) $this->config['accessKeySecret'], true));
        $param = [
            'Cache-Control' => 'max-age=2592000',
            'Content-Disposition' => 'attachment; filename=' . $filename,
            'OSSAccessKeyId' => $this->config['accessKeyId'],
            'policy' => $policy,
            'Signature' => $signature,
            'key' => $key,
            'success_action_status' => '200',
        ];
        return ['url' => $url, 'post' => $param];
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        $timeout = 315360000;
        $encodedFilename = '"' . $filename . '"; filename*=utf-8\'\'' . rawurlencode($filename);
        if (!$contentType) {
            $options = [
                'response-content-type' => 'application/force-download',
                'response-content-disposition' => 'attachment; filename=' . $encodedFilename,
            ];
        } else {
            $options = [
                'response-content-type' => $contentType,
                'response-content-disposition' => 'inline; filename=' . $encodedFilename,
            ];
        }
        try {
            $url = (string) $this->ossClient->signUrl($this->bucket, $this->filepath . $name, $timeout, 'GET', $options);
            if (!empty($this->config['downfile_domain'])) {
                $urlArr = parse_url($url);
                if (is_array($urlArr) && isset($urlArr['scheme'], $urlArr['host'])) {
                    $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
                    $url = str_replace($urlArr['scheme'] . '://' . $urlArr['host'], $protocol . $this->config['downfile_domain'], $url);
                }
            } else {
                $url = str_replace('http://', 'https://', $url);
            }
            return $url;
        } catch (\OSS\Core\OssException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }
}
