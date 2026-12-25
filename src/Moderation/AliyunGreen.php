<?php

declare(strict_types=1);

namespace RainbowDrive\Moderation;

class AliyunGreen
{
    private const CONNECT_TIMEOUT = 10;
    private const READ_TIMEOUT = 30;
    private const HEADER_SEPARATOR = "\n";
    private const MAX_RETRY_NUMBER = 3;

    private string $accessKeyId;
    private string $accessKeySecret;
    private array $headers = [];
    private string $content = '';
    private string $dateTimeFormat = "D, d M Y H:i:s \G\M\T";
    private string $requestScheme = 'http';
    private string $domain = 'green.cn-beijing.aliyuncs.com';
    private string $regionId = 'cn-beijing';
    private string $uriPattern = '/green/image/scan';
    private string $method = 'POST';
    private string $acceptFormat = 'JSON';
    private string $version = '2018-05-09';

    public function __construct(string $accessKeyId, string $accessKeySecret, string $regionId = 'cn-beijing')
    {
        if ($regionId === '') {
            $regionId = 'cn-beijing';
        }
        $this->accessKeyId = $accessKeyId;
        $this->accessKeySecret = $accessKeySecret;
        $this->regionId = $regionId;
        $this->domain = 'green.' . $regionId . '.aliyuncs.com';
    }

    public function doCheck(array $dataParameters): mixed
    {
        $this->content = (string) json_encode($dataParameters);
        $requestUrl = $this->composeUrl();
        $response = $this->sendCurl($requestUrl, $this->method, $this->content, $this->headers);
        $retryTimes = 1;
        while ($response['status'] >= 500 && $retryTimes < self::MAX_RETRY_NUMBER) {
            $requestUrl = $this->composeUrl();
            $response = $this->sendCurl($requestUrl, $this->method, $this->content, $this->headers);
            $retryTimes++;
        }
        return json_decode($response['body']);
    }

    private function signString(string $source, string $accessSecret): string
    {
        return base64_encode(hash_hmac('sha1', $source, $accessSecret, true));
    }

    private function composeUrl(): string
    {
        $this->headers['x-acs-version'] = $this->version;
        $this->prepareHeader();
        $signString = $this->method . self::HEADER_SEPARATOR;
        if (array_key_exists('Accept', $this->headers)) {
            $signString .= $this->headers['Accept'];
        }
        $signString .= self::HEADER_SEPARATOR;
        if (array_key_exists('Content-MD5', $this->headers)) {
            $signString .= $this->headers['Content-MD5'];
        }
        $signString .= self::HEADER_SEPARATOR;
        if (array_key_exists('Content-Type', $this->headers)) {
            $signString .= $this->headers['Content-Type'];
        }
        $signString .= self::HEADER_SEPARATOR;
        if (array_key_exists('Date', $this->headers)) {
            $signString .= $this->headers['Date'];
        }
        $signString .= self::HEADER_SEPARATOR;
        $signString .= $this->buildCanonicalHeaders();
        $queryString = $this->uriPattern;
        $signString .= $queryString;
        $this->headers['Authorization'] = 'acs ' . $this->accessKeyId . ':' . $this->signString($signString, $this->accessKeySecret);
        return $this->requestScheme . '://' . $this->domain . $queryString;
    }

    private function prepareHeader(): void
    {
        $this->headers['Date'] = gmdate($this->dateTimeFormat);
        if ($this->acceptFormat === 'JSON') {
            $accept = 'application/json';
        } elseif ($this->acceptFormat === 'XML') {
            $accept = 'application/xml';
        } else {
            $accept = 'application/octet-stream';
        }
        $this->headers['Accept'] = $accept;
        $this->headers['x-acs-signature-method'] = 'HMAC-SHA1';
        $this->headers['x-acs-signature-version'] = '1.0';
        $this->headers['x-acs-region-id'] = $this->regionId;
        if ($this->content !== '') {
            $this->headers['Content-MD5'] = base64_encode(md5($this->content, true));
        }
        if ($this->acceptFormat === 'JSON') {
            $this->headers['Content-Type'] = 'application/json;charset=utf-8';
        } else {
            $this->headers['Content-Type'] = 'application/octet-stream;charset=utf-8';
        }
    }

    private function buildCanonicalHeaders(): string
    {
        $sortMap = [];
        foreach ($this->headers as $headerKey => $headerValue) {
            $key = strtolower((string) $headerKey);
            if (str_starts_with($key, 'x-acs-')) {
                $sortMap[$key] = (string) $headerValue;
            }
        }
        ksort($sortMap);
        $headerString = '';
        foreach ($sortMap as $sortMapKey => $sortMapValue) {
            $headerString .= $sortMapKey . ':' . $sortMapValue . self::HEADER_SEPARATOR;
        }
        return $headerString;
    }

    private function sendCurl(string $url, string $httpMethod, string $postFields, array $headers): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $httpMethod);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_FAILONERROR, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postFields);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::READ_TIMEOUT);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, self::CONNECT_TIMEOUT);
        if (strlen($url) > 5 && stripos($url, 'https') === 0) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        }
        if ($headers !== []) {
            $httpHeaders = [];
            foreach ($headers as $key => $value) {
                $httpHeaders[] = $key . ':' . $value;
            }
            curl_setopt($ch, CURLOPT_HTTPHEADER, $httpHeaders);
        }
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($errno !== 0) {
            throw new \RuntimeException('Server unreachable: Errno: ' . $errno . ' ' . $error, $errno);
        }
        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
        ];
    }
}
