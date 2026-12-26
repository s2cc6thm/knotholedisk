<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage\Client;

use Obs\Internal\Common\Model;
use Obs\ObsClient;

final class ObsClientAdapter
{
    public function __construct(private ObsClient $client)
    {
    }

    public function raw(): ObsClient
    {
        return $this->client;
    }

    public function getObjectMetadata(array $params): array
    {
        return $this->toArray($this->client->__call('getObjectMetadata', [$params]));
    }

    public function getObject(array $params): array
    {
        return $this->toArray($this->client->__call('getObject', [$params]));
    }

    public function putObject(array $params): array
    {
        return $this->toArray($this->client->__call('putObject', [$params]));
    }

    public function deleteObject(array $params): array
    {
        return $this->toArray($this->client->__call('deleteObject', [$params]));
    }

    public function createPostSignature(array $params): array
    {
        return $this->toArray($this->client->createPostSignature($params));
    }

    public function createSignedUrl(array $params): array
    {
        return $this->toArray($this->client->createSignedUrl($params));
    }

    private function toArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value instanceof Model) {
            $data = $value->toArray();
            return is_array($data) ? $data : [];
        }
        return [];
    }
}
