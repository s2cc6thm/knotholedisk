<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage\Client;

use GuzzleHttp\Command\ResultInterface;
use Qcloud\Cos\Client;

final class QcloudClientAdapter
{
    public function __construct(private Client $client)
    {
    }

    public function raw(): Client
    {
        return $this->client;
    }

    public function headObject(array $params): array
    {
        return $this->toArray($this->client->__call('headObject', [$params]));
    }

    public function getObject(array $params): array
    {
        return $this->toArray($this->client->__call('getObject', [$params]));
    }

    public function deleteObject(array $params): array
    {
        return $this->toArray($this->client->__call('deleteObject', [$params]));
    }

    public function upload(string $bucket, string $key, mixed $body): void
    {
        $this->client->upload($bucket, $key, $body);
    }

    public function getObjectUrl(string $bucket, string $key, string $expires, array $args): string
    {
        return (string) $this->client->getObjectUrl($bucket, $key, $expires, $args);
    }

    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value instanceof ResultInterface) {
            $data = $value->toArray();
            return is_array($data) ? $data : [];
        }
        return [];
    }
}
