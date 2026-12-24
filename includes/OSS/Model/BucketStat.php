<?php

namespace OSS\Model;








class BucketStat
{
    




    public function getStorage()
    {
        return $this->storage;
    }

    




    public function getObjectCount()
    {
        return $this->objectCount;
    }

    




    public function getMultipartUploadCount()
    {
        return $this->multipartUploadCount;
    }

    




    public function getLiveChannelCount()
    {
        return $this->liveChannelCount;
    }

    




    public function getLastModifiedTime()
    {
        return $this->lastModifiedTime;
    }

    




    public function getStandardStorage()
    {
        return $this->standardStorage;
    }

    




    public function getStandardObjectCount()
    {
        return $this->standardObjectCount;
    }

    




    public function getInfrequentAccessStorage()
    {
        return $this->infrequentAccessStorage;
    }

    




    public function getInfrequentAccessRealStorage()
    {
        return $this->infrequentAccessRealStorage;
    }

    




    public function getInfrequentAccessObjectCount()
    {
        return $this->infrequentAccessObjectCount;
    }

    




    public function getArchiveStorage()
    {
        return $this->archiveStorage;
    }

    




    public function getArchiveRealStorage()
    {
        return $this->archiveRealStorage;
    }
    




    public function getArchiveObjectCount()
    {
        return $this->archiveObjectCount;
    }

    




    public function getColdArchiveStorage()
    {
        return $this->coldArchiveStorage;
    }

    




    public function getColdArchiveRealStorage()
    {
        return $this->coldArchiveRealStorage;
    }

    




    public function getColdArchiveObjectCount()
    {
        return $this->coldArchiveObjectCount;
    }

    






    public function parseFromXml($strXml)
    {
        $xml = simplexml_load_string($strXml);
        if (isset($xml->Storage) ) {
            $this->storage = intval($xml->Storage);
        }
        if (isset($xml->ObjectCount) ) {
            $this->objectCount = intval($xml->ObjectCount);
        }
        if (isset($xml->MultipartUploadCount) ) {
            $this->multipartUploadCount = intval($xml->MultipartUploadCount);
        }
        if (isset($xml->LiveChannelCount) ) {
            $this->liveChannelCount = intval($xml->LiveChannelCount);
        }
        if (isset($xml->LastModifiedTime) ) {
            $this->lastModifiedTime = intval($xml->LastModifiedTime);
        }
        if (isset($xml->StandardStorage) ) {
            $this->standardStorage = intval($xml->StandardStorage);
        }
        if (isset($xml->StandardObjectCount) ) {
            $this->standardObjectCount = intval($xml->StandardObjectCount);
        }
        if (isset($xml->InfrequentAccessStorage) ) {
            $this->infrequentAccessStorage = intval($xml->InfrequentAccessStorage);
        }
        if (isset($xml->InfrequentAccessRealStorage) ) {
            $this->infrequentAccessRealStorage = intval($xml->InfrequentAccessRealStorage);
        }
        if (isset($xml->InfrequentAccessObjectCount) ) {
            $this->infrequentAccessObjectCount = intval($xml->InfrequentAccessObjectCount);
        }
        if (isset($xml->ArchiveStorage) ) {
            $this->archiveStorage = intval($xml->ArchiveStorage);
        }
        if (isset($xml->ArchiveRealStorage) ) {
            $this->archiveRealStorage = intval($xml->ArchiveRealStorage);
        }
        if (isset($xml->ArchiveObjectCount) ) {
            $this->archiveObjectCount = intval($xml->ArchiveObjectCount);
        }
        if (isset($xml->ColdArchiveStorage) ) {
            $this->coldArchiveStorage = intval($xml->ColdArchiveStorage);
        }
        if (isset($xml->ColdArchiveRealStorage) ) {
            $this->coldArchiveRealStorage = intval($xml->ColdArchiveRealStorage);
        }
        if (isset($xml->ColdArchiveObjectCount) ) {
            $this->coldArchiveObjectCount = intval($xml->ColdArchiveObjectCount);
        }
    }
    
    




    private $storage;
    




    private $objectCount;

    




    private $multipartUploadCount;

    



    private $liveChannelCount;

    



    private $lastModifiedTime;

    



    private $standardStorage;

    



    private $standardObjectCount;

    



    private $infrequentAccessStorage;

    



    private $infrequentAccessRealStorage;

    



    private $infrequentAccessObjectCount;

    



    private $archiveStorage;

    



    private $archiveRealStorage;

    



    private $archiveObjectCount;

    



    private $coldArchiveStorage;

    



    private $coldArchiveRealStorage;

    



    private $coldArchiveObjectCount;

}