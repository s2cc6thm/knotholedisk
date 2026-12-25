<?php

declare(strict_types=1);

namespace RainbowDrive\Storage\Driver;

use Qcloud\Cos\Client;
use Qcloud\Cos\Exception\ServiceResponseException;
use RainbowDrive\Storage\Client\QcloudClientAdapter;
use RainbowDrive\Storage\StorageInterface;

class QcloudStorage implements StorageInterface
{
    private array $config;
    private string $bucket;
    private QcloudClientAdapter $cosClient;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->bucket = (string) $config['bucket'];
        $this->config = $config;
        $this->cosClient = new QcloudClientAdapter(new Client([
            'region' => $config['region'],
            'schema' => 'http',
            'verify' => false,
            'credentials' => [
                'secretId' => $config['secretId'],
                'secretKey' => $config['secretKey'],
            ],
        ]));
    }

    public function getClient(): mixed
    {
        return $this->cosClient->raw();
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        try {
            $this->cosClient->headObject(['Bucket' => $this->bucket, 'Key' => $this->filepath . $name]);
            return true;
        } catch (ServiceResponseException $e) {
            return false;
        }
    }

    public function get(string $name): string|false
    {
        try {
            $content = $this->cosClient->getObject(['Bucket' => $this->bucket, 'Key' => $this->filepath . $name]);
            return (string) $content['Body'];
        } catch (ServiceResponseException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        $options = [];
        if (is_array($range)) {
            $options['Range'] = 'bytes=' . $range[0] . '-' . $range[1];
        }
        try {
            $content = $this->cosClient->getObject(['Bucket' => $this->bucket, 'Key' => $this->filepath . $name] + $options);
            echo $content['Body'];
            return true;
        } catch (ServiceResponseException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        try {
            $handle = fopen($tmpfile, 'rb');
            if ($handle === false) {
                $this->errmsg = __FUNCTION__ . ': Unable to open file';
                return false;
            }
            $this->cosClient->upload($this->bucket, $this->filepath . $name, $handle);
            return true;
        } catch (ServiceResponseException $e) {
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
            $objectMeta = $this->cosClient->headObject(['Bucket' => $this->bucket, 'Key' => $this->filepath . $name]);
            return [
                'length' => $objectMeta['ContentLength'],
                'content_type' => $objectMeta['ContentType'],
            ];
        } catch (ServiceResponseException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function delete(string $name): bool
    {
        try {
            $this->cosClient->deleteObject(['Bucket' => $this->bucket, 'Key' => $this->filepath . $name]);
            return true;
        } catch (ServiceResponseException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $url = 'https://' . $this->bucket . '.cos.' . $this->config['region'] . '.myqcloud.com/';
        $key = $this->filepath . $name;
        $expire = 3600;
        $now = time();
        $expiration = date("Y-m-d\TH:i:s.000\Z", $now + $expire);
        $keyTime = $now . ';' . ($now + $expire);
        $conditions = [
            ['bucket' => $this->bucket],
            ['eq', '$key', $key],
        ];
        if ($maxFileSize > 0) {
            $conditions[] = ['content-length-range', 1, $maxFileSize];
        }
        $conditions[] = ['q-sign-algorithm' => 'sha1'];
        $conditions[] = ['q-ak' => $this->config['secretId']];
        $conditions[] = ['q-sign-time' => $keyTime];
        $policyParam = [
            'expiration' => $expiration,
            'conditions' => $conditions,
        ];
        $policy = (string) json_encode($policyParam, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $signKey = hash_hmac('sha1', $keyTime, (string) $this->config['secretKey']);
        $stringToSign = hash('sha1', $policy);
        $signature = hash_hmac('sha1', $stringToSign, $signKey);
        $param = [
            'Cache-Control' => 'max-age=2592000',
            'Content-Disposition' => 'attachment; filename=' . $filename,
            'key' => $key,
            'success_action_status' => '200',
            'policy' => base64_encode($policy),
            'q-sign-algorithm' => 'sha1',
            'q-ak' => $this->config['secretId'],
            'q-key-time' => $keyTime,
            'q-signature' => $signature,
        ];
        return ['url' => $url, 'post' => $param];
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        $encodedFilename = '"' . $filename . '"; filename*=utf-8\'\'' . rawurlencode($filename);
        if (!$contentType) {
            $options = [
                'ResponseContentType' => 'application/force-download',
                'ResponseContentDisposition' => 'attachment; filename=' . $encodedFilename,
            ];
        } else {
            $options = [
                'ResponseContentType' => $contentType,
                'ResponseContentDisposition' => 'inline; filename=' . $encodedFilename,
            ];
        }
        try {
            $url = $this->cosClient->getObjectUrl($this->bucket, $this->filepath . $name, '+10 years', $options);
            if (!empty($this->config['downfile_domain'])) {
                $urlArr = parse_url($url);
                if (is_array($urlArr) && isset($urlArr['scheme'], $urlArr['host'])) {
                    $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
                    $url = str_replace($urlArr['scheme'] . '://' . $urlArr['host'], $protocol . $this->config['downfile_domain'], $url);
                }
            }
            return $url;
        } catch (ServiceResponseException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }
}
