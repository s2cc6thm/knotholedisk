<?php

declare(strict_types=1);

namespace RainbowDrive\Storage\Driver;

use RainbowDrive\Storage\StorageInterface;

class UpyunStorage implements StorageInterface
{
    private array $config;
    private \Upyun\Upyun $client;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->config = $config;
        $serviceConfig = new \Upyun\Config($config['serviceName'], $config['operatorName'], $config['operatorPwd']);
        $this->client = new \Upyun\Upyun($serviceConfig);
    }

    public function getClient(): mixed
    {
        return $this->client;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        try {
            return (bool) $this->client->has($this->filepath . $name);
        } catch (\Exception $e) {
            return false;
        }
    }

    public function get(string $name): string|false
    {
        try {
            $content = $this->client->read($this->filepath . $name);
            return $content === false ? false : (string) $content;
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        try {
            $body = $this->client->read($this->filepath . $name, true);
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
        $params = ['Content-Type' => $contentType];
        try {
            $handle = fopen($tmpfile, 'rb');
            if ($handle === false) {
                $this->errmsg = __FUNCTION__ . ': Unable to open file';
                return false;
            }
            $this->client->write($this->filepath . $name, $handle, $params);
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
            $info = $this->client->info($this->filepath . $name);
            $mimetype = $this->client->getMimetype($this->filepath . $name);
            return [
                'length' => $info['x-upyun-file-size'],
                'content_type' => $mimetype,
            ];
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function delete(string $name): bool
    {
        try {
            return (bool) $this->client->delete($this->filepath . $name);
        } catch (\Exception $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->getMessage();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $params = [];
        if ($maxFileSize > 0) {
            $params['content-length-range'] = '1,' . $maxFileSize;
        }
        $result = $this->client->getUploadParam($this->filepath . $name, $params);
        $post = [
            'policy' => $result['policy'],
            'authorization' => $result['authorization'],
        ];
        return ['url' => $result['url'], 'post' => $post];
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        if (empty($this->config['downfile_domain'])) {
            $this->errmsg = '文件下载域名不能为空';
            return false;
        }
        $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
        return $protocol . $this->config['downfile_domain'] . '/' . $this->filepath . $name;
    }
}
