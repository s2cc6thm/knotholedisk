<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage\Driver;

use GuzzleHttp\Client;
use Psr\Http\Message\ResponseInterface;
use KnotholeDisk\Storage\StorageInterface;

class RainyunStorage implements StorageInterface
{
    private array $config;
    private string $bucket;
    private string $endpoint;
    private string $accessKey;
    private string $secretKey;
    private Client $client;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->bucket = (string) $config['bucket'];
        $this->endpoint = (string) $config['endpoint'];
        $this->accessKey = (string) $config['accessKey'];
        $this->secretKey = (string) $config['secretKey'];
        $this->config = $config;
        if (!preg_match('/^https?:\/\//', $this->endpoint)) {
            $this->endpoint = 'https://' . $this->endpoint;
        }
        $this->client = new Client([
            'timeout' => 60,
            'verify' => false,
        ]);
    }

    public function getClient(): mixed
    {
        return $this->client;
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    private function generateSignature(string $method, string $uri, array $headers = [], string $payload = ''): array
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T');
        $headers['Date'] = $date;
        $stringToSign = $method . "\n";
        $stringToSign .= "\n";
        $stringToSign .= ($headers['Content-Type'] ?? '') . "\n";
        $stringToSign .= $date . "\n";
        $canonicalizedHeaders = [];
        foreach ($headers as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (str_starts_with($lowerKey, 'x-amz-')) {
                $canonicalizedHeaders[$lowerKey] = $lowerKey . ':' . trim((string) $value);
            }
        }
        ksort($canonicalizedHeaders);
        $stringToSign .= implode("\n", $canonicalizedHeaders);
        if ($canonicalizedHeaders !== []) {
            $stringToSign .= "\n";
        }
        $stringToSign .= '/' . $this->bucket . '/' . $uri;
        $signature = base64_encode(hash_hmac('sha1', $stringToSign, $this->secretKey, true));
        return [
            'date' => $date,
            'signature' => $signature,
            'auth' => 'AWS ' . $this->accessKey . ':' . $signature,
        ];
    }

    private function s3Request(string $method, string $uri, array $headers = [], mixed $body = null): ResponseInterface|false
    {
        $signInfo = $this->generateSignature($method, $uri, $headers);
        $url = $this->endpoint . '/' . $this->bucket . '/' . $uri;
        $requestHeaders = [
            'Date' => $signInfo['date'],
            'Authorization' => $signInfo['auth'],
        ];
        foreach ($headers as $key => $value) {
            $requestHeaders[$key] = $value;
        }
        $options = [
            'headers' => $requestHeaders,
        ];
        if ($body !== null) {
            $options['body'] = $body;
        }
        try {
            return $this->client->request($method, $url, $options);
        } catch (\Exception $e) {
            $this->errmsg = $e->getMessage();
            return false;
        }
    }

    public function exists(string $name): bool
    {
        $uri = $this->filepath . $name;
        $response = $this->s3Request('HEAD', $uri);
        return $response !== false && $response->getStatusCode() === 200;
    }

    public function get(string $name): string|false
    {
        $uri = $this->filepath . $name;
        $response = $this->s3Request('GET', $uri);
        if ($response === false) {
            return false;
        }
        return (string) $response->getBody();
    }

    public function downfile(string $name, mixed $range = false): bool
    {
        $uri = $this->filepath . $name;
        $headers = [];
        if (is_array($range)) {
            $headers['Range'] = 'bytes=' . $range[0] . '-' . $range[1];
        }
        $response = $this->s3Request('GET', $uri, $headers);
        if ($response === false) {
            return false;
        }
        $body = $response->getBody();
        while (!$body->eof()) {
            echo $body->read(102400);
            flush();
        }
        return true;
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        $uri = $this->filepath . $name;
        $headers = [];
        if ($contentType !== null && $contentType !== '') {
            $headers['Content-Type'] = $contentType;
        }
        $body = fopen($tmpfile, 'rb');
        if ($body === false) {
            $this->errmsg = __FUNCTION__ . ': Unable to open file';
            return false;
        }
        $response = $this->s3Request('PUT', $uri, $headers, $body);
        if ($response === false) {
            return false;
        }
        return $response->getStatusCode() === 200;
    }

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        return $this->upload($name, $tmpfile, $contentType);
    }

    public function getinfo(string $name): array|false
    {
        $uri = $this->filepath . $name;
        $response = $this->s3Request('HEAD', $uri);
        if ($response === false) {
            return false;
        }
        return [
            'length' => $response->getHeaderLine('Content-Length'),
            'content_type' => $response->getHeaderLine('Content-Type'),
        ];
    }

    public function delete(string $name): bool
    {
        $uri = $this->filepath . $name;
        $response = $this->s3Request('DELETE', $uri);
        if ($response === false) {
            return false;
        }
        return $response->getStatusCode() === 204 || $response->getStatusCode() === 200;
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $uri = $this->filepath . $name;
        $url = $this->endpoint . '/' . $this->bucket . '/' . $uri;
        $expires = time() + 3600;
        $signInfo = $this->generateSignature('PUT', $uri, ['Content-Type' => 'application/octet-stream']);
        $post = [
            'key' => $uri,
            'policy' => base64_encode((string) json_encode([
                'expiration' => date('Y-m-d\TH:i:s.000\Z', $expires),
                'conditions' => [
                    ['bucket' => $this->bucket],
                    ['eq', '$key', $uri],
                ],
            ])),
            'Signature' => $signInfo['signature'],
            'AWSAccessKeyId' => $this->accessKey,
            'success_action_status' => '200',
        ];
        return ['url' => $url, 'post' => $post];
    }

    public function getDownUrl(string $name, string $filename = '', ?string $contentType = null): string|false
    {
        $uri = $this->filepath . $name;
        $url = $this->endpoint . '/' . $this->bucket . '/' . $uri;
        $expires = time() + 315360000;
        $signInfo = $this->generateSignature('GET', $uri);
        $url .= '?AWSAccessKeyId=' . $this->accessKey
            . '&Expires=' . $expires
            . '&Signature=' . urlencode($signInfo['signature']);
        if (!empty($this->config['downfile_domain'])) {
            $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
            $url = $protocol . $this->config['downfile_domain'] . '/' . $uri;
        }
        if ($filename !== '') {
            if ($contentType !== null && $contentType !== '') {
                $url .= '&response-content-type=' . urlencode($contentType);
                $url .= '&response-content-disposition=' . urlencode('inline; filename=' . $filename);
            } else {
                $url .= '&response-content-type=' . urlencode('application/force-download');
                $url .= '&response-content-disposition=' . urlencode('attachment; filename=' . $filename);
            }
        }
        return $url;
    }
}
