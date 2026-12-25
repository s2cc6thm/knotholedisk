<?php

declare(strict_types=1);

namespace RainbowDrive\Storage\Driver;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7;
use RainbowDrive\Storage\StorageInterface;

class QiniuStorage implements StorageInterface
{
    private array $config;
    private string $bucket;
    private \Qiniu\Auth $auth;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->bucket = (string) $config['bucket'];
        $this->config = $config;
        $this->auth = new \Qiniu\Auth($config['accessKey'], $config['secretKey']);
    }

    public function getClient(): mixed
    {
        return $this->auth;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        try {
            $bucketMgr = new \Qiniu\Storage\BucketManager($this->auth);
            [$res] = $bucketMgr->stat($this->bucket, $this->filepath . $name);
            return $res !== null;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function get(string $name): string|false
    {
        try {
            $url = $this->getDownUrl($name);
            if ($url === false) {
                return false;
            }
            $client = new Client(['timeout' => 30]);
            $request = new Psr7\Request('GET', $url);
            $response = $client->send($request);
            $body = $response->getBody();
            return $body->getContents();
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        $headers = [];
        if (is_array($range)) {
            $headers['Range'] = 'bytes=' . $range[0] . '-' . $range[1];
        }
        try {
            $url = $this->getDownUrl($name);
            if ($url === false) {
                return false;
            }
            $client = new Client(['timeout' => 30]);
            $request = new Psr7\Request('GET', $url, $headers);
            $response = $client->send($request);
            $body = $response->getBody();
            while (!$body->eof()) {
                echo $body->read(102400);
            }
            return true;
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        try {
            $token = $this->auth->uploadToken($this->bucket);
            $uploadMgr = new \Qiniu\Storage\UploadManager();
            $uploadMgr->putFile($token, $this->filepath . $name, $tmpfile);
            return true;
        } catch (\Exception $e) {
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
            $bucketMgr = new \Qiniu\Storage\BucketManager($this->auth);
            [$res, $err] = $bucketMgr->stat($this->bucket, $this->filepath . $name);
            if ($res !== null) {
                return [
                    'length' => $res['fsize'],
                    'content_type' => $res['fsize'],
                ];
            }
            $this->errmsg = $err ? $err->message() : 'Unknown Error';
            return false;
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function delete(string $name): bool
    {
        try {
            $bucketMgr = new \Qiniu\Storage\BucketManager($this->auth);
            [, $err] = $bucketMgr->delete($this->bucket, $this->filepath . $name);
            if ($err === null) {
                return true;
            }
            $this->errmsg = $err->message();
            return false;
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $config = new \Qiniu\Config();
        $config->useHTTPS = true;
        [$upHost, $err] = $config->getUpHostV2($this->config['accessKey'], $this->bucket);
        if ($err !== null) {
            $this->errmsg = $err->message();
            return false;
        }
        $key = $this->filepath . $name;
        $policy = [];
        if ($maxFileSize > 0) {
            $policy['fsizeLimit'] = $maxFileSize;
        }
        $token = $this->auth->uploadToken($this->bucket, $key, 3600, $policy);
        $post = [
            'key' => $key,
            'token' => $token,
        ];
        return ['url' => $upHost, 'post' => $post];
    }

    public function getDownUrl(string $name, string $filename = '', ?string $contentType = null): string|false
    {
        $expires = 315360000;
        $downfileDomain = (empty($this->config['downfile_type']) || empty($this->config['downfile_domain']))
            ? (string) ($this->config['domain'] ?? '')
            : (string) $this->config['downfile_domain'];
        $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
        $url = $protocol . $downfileDomain . '/' . $this->filepath . $name;
        if ($filename !== '' && $contentType === null) {
            $url .= '?attname=' . rawurlencode($filename);
        }
        return (string) $this->auth->privateDownloadUrl($url, $expires);
    }
}
