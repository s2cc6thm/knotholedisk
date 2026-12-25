<?php

declare(strict_types=1);

namespace RainbowDrive\Storage\Driver;

use Obs\ObsClient;
use Obs\ObsException;
use RainbowDrive\Storage\Client\ObsClientAdapter;
use RainbowDrive\Storage\StorageInterface;

class ObsStorage implements StorageInterface
{
    private array $config;
    private string $bucket;
    private ObsClientAdapter $obsClient;
    private ?string $errmsg = null;
    private string $filepath = 'file/';

    public function __construct(array $config)
    {
        $this->bucket = (string) $config['bucket'];
        $this->config = $config;
        $this->obsClient = new ObsClientAdapter(new ObsClient([
            'key' => $config['accessKey'],
            'secret' => $config['secretKey'],
            'endpoint' => $config['endpoint'],
            'ssl_verify' => false,
        ]));
    }

    public function getClient(): mixed
    {
        return $this->obsClient->raw();
    }

    public function errmsg(): ?string
    {
        return $this->errmsg;
    }

    public function exists(string $name): bool
    {
        try {
            $this->obsClient->getObjectMetadata([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
            ]);
            return true;
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            return false;
        }
    }

    public function get(string $name): string|false
    {
        try {
            $resp = $this->obsClient->getObject([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
            ]);
            return (string) $resp['Body'];
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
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
            $resp = $this->obsClient->getObject([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
                'SaveAsStream' => true,
            ] + $options);
            while (!$resp['Body']->eof()) {
                echo $resp['Body']->read(102400);
            }
            return true;
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool
    {
        try {
            $this->obsClient->putObject([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
                'SourceFile' => $tmpfile,
            ]);
            return true;
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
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
            $objectMeta = $this->obsClient->getObjectMetadata([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
            ]);
            return [
                'length' => $objectMeta['ContentLength'],
                'content_type' => $objectMeta['ContentType'],
            ];
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function delete(string $name): bool
    {
        try {
            $this->obsClient->deleteObject([
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
            ]);
            return true;
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false
    {
        $key = $this->filepath . $name;
        $url = 'https://' . $this->bucket . '.' . $this->config['endpoint'] . '/';
        $formParams = [
            'Cache-Control' => 'max-age=2592000',
            'Content-Disposition' => 'attachment; filename=' . $filename,
            'success_action_status' => '200',
        ];
        try {
            $resp = $this->obsClient->createPostSignature([
                'Bucket' => $this->bucket,
                'Key' => $key,
                'Expires' => 3600,
                'FormParams' => $formParams,
            ]);
            $param = $formParams + [
                'key' => $key,
                'AccessKeyId' => $this->config['accessKey'],
                'policy' => $resp['Policy'],
                'signature' => $resp['Signature'],
            ];
            return ['url' => $url, 'post' => $param];
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            trigger_error($this->errmsg);
            return false;
        }
    }

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false
    {
        $expires = 315360000;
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
            $resp = $this->obsClient->createSignedUrl([
                'Method' => 'GET',
                'Bucket' => $this->bucket,
                'Key' => $this->filepath . $name,
                'Expires' => $expires,
                'QueryParams' => $options,
            ]);
            $url = (string) $resp['SignedUrl'];
            if (!empty($this->config['downfile_domain'])) {
                $urlArr = parse_url($url);
                if (is_array($urlArr) && isset($urlArr['scheme'], $urlArr['host'])) {
                    $protocol = intval($this->config['downfile_protocol'] ?? 0) === 1 ? 'https://' : 'http://';
                    $url = str_replace($urlArr['scheme'] . '://' . $urlArr['host'], $protocol . $this->config['downfile_domain'], $url);
                }
            }
            return $url;
        } catch (ObsException $e) {
            $this->errmsg = __FUNCTION__ . ': ' . $e->__toString();
            trigger_error($this->errmsg);
            return false;
        }
    }
}
