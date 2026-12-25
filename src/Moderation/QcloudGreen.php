<?php

declare(strict_types=1);

namespace RainbowDrive\Moderation;

class QcloudGreen
{
    private string $secretId;
    private string $secretKey;
    private string $endpoint = 'ims.tencentcloudapi.com';
    private string $service = 'ims';
    private string $version = '2020-12-29';
    private string $region = 'ap-guangzhou';

    public function __construct(string $secretId, string $secretKey, string $region = 'ap-guangzhou')
    {
        $this->secretId = $secretId;
        $this->secretKey = $secretKey;
        $this->region = $region !== '' ? $region : 'ap-guangzhou';
    }

    public function ImageModeration(string $fileUrl): array|false
    {
        $action = 'ImageModeration';
        $param = [
            'FileUrl' => $fileUrl,
        ];
        return $this->sendRequest($action, $param);
    }

    private function sendRequest(string $action, array $param): array|false
    {
        $payload = (string) json_encode($param);
        $time = time();
        $authorization = $this->generateSign($payload, $time);
        $header = [
            'Authorization: ' . $authorization,
            'Content-Type: application/json; charset=utf-8',
            'X-TC-Action: ' . $action,
            'X-TC-Timestamp: ' . $time,
            'X-TC-Version: ' . $this->version,
            'X-TC-Region: ' . $this->region,
        ];
        return $this->curlPost($payload, $header);
    }

    private function generateSign(string $payload, int $time): string
    {
        $algorithm = 'TC3-HMAC-SHA256';
        $httpRequestMethod = 'POST';
        $canonicalUri = '/';
        $canonicalQueryString = '';
        $canonicalHeaders = "content-type:application/json; charset=utf-8\n" . 'host:' . $this->endpoint . "\n";
        $signedHeaders = 'content-type;host';
        $hashedRequestPayload = hash('SHA256', $payload);
        $canonicalRequest = $httpRequestMethod . "\n"
            . $canonicalUri . "\n"
            . $canonicalQueryString . "\n"
            . $canonicalHeaders . "\n"
            . $signedHeaders . "\n"
            . $hashedRequestPayload;
        $date = gmdate('Y-m-d', $time);
        $credentialScope = $date . '/' . $this->service . '/tc3_request';
        $hashedCanonicalRequest = hash('SHA256', $canonicalRequest);
        $stringToSign = $algorithm . "\n"
            . $time . "\n"
            . $credentialScope . "\n"
            . $hashedCanonicalRequest;
        $secretDate = hash_hmac('SHA256', $date, 'TC3' . $this->secretKey, true);
        $secretService = hash_hmac('SHA256', $this->service, $secretDate, true);
        $secretSigning = hash_hmac('SHA256', 'tc3_request', $secretService, true);
        $signature = hash_hmac('SHA256', $stringToSign, $secretSigning);
        return $algorithm
            . ' Credential=' . $this->secretId . '/' . $credentialScope
            . ', SignedHeaders=content-type;host, Signature=' . $signature;
    }

    private function curlPost(string $payload, array $header): array|false
    {
        $url = 'https://' . $this->endpoint . '/';
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        $json = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($httpCode === 200 && is_string($json)) {
            $arr = json_decode($json, true);
            if (is_array($arr) && isset($arr['Response']) && is_array($arr['Response'])) {
                return $arr['Response'];
            }
        }
        return false;
    }
}
