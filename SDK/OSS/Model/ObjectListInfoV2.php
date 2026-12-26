<?php

namespace OSS\Model;








class ObjectListInfoV2
{
    














    public function __construct($bucketName, $prefix, $maxKeys, $delimiter, $isTruncated, array $objectList, array $prefixList, $continuationToken, $nextContinuationToken, $startAfter, $keyCount)
    {
        $this->bucketName = $bucketName;
        $this->prefix = $prefix;
        $this->maxKeys = $maxKeys;
        $this->delimiter = $delimiter;
        $this->isTruncated = $isTruncated;
        $this->objectList = $objectList;
        $this->prefixList = $prefixList;
        $this->continuationToken = $continuationToken;
        $this->nextContinuationToken = $nextContinuationToken;
        $this->startAfter = $startAfter;
        $this->keyCount = $keyCount;
    }

    


    public function getBucketName()
    {
        return $this->bucketName;
    }

    


    public function getPrefix()
    {
        return $this->prefix;
    }

    


    public function getMaxKeys()
    {
        return $this->maxKeys;
    }

    


    public function getDelimiter()
    {
        return $this->delimiter;
    }

    


    public function getIsTruncated()
    {
        return $this->isTruncated;
    }

    




    public function getObjectList()
    {
        return $this->objectList;
    }

    




    public function getPrefixList()
    {
        return $this->prefixList;
    }

    


    public function getContinuationToken()
    {
        return $this->continuationToken;
    }
    
    


    public function getNextContinuationToken()
    {
        return $this->nextContinuationToken;
    }
    
    


    public function getStartAfter()
    {
        return $this->startAfter;
    }

    


    public function getKeyCount()
    {
        return $this->keyCount;
    }

    private $bucketName = "";
    private $prefix = "";
    private $maxKeys = 0;
    private $delimiter = "";
    private $isTruncated = null;
    private $objectList = array();
    private $prefixList = array();
    private $nextContinuationToken = "";
    private $continuationToken = "";
    private $startAfter = "";
    private $keyCount = 0;
}