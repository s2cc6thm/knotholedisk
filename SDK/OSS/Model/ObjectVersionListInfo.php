<?php

namespace OSS\Model;








class ObjectVersionListInfo
{
    















    public function __construct($bucketName, $prefix, $keyMarker, $nextKeyMarker, $versionIdMarker, $nextVersionIdMarker
        , $maxKeys, $delimiter, $isTruncated
        , array $objectversionList, array $deleteMarkerList, array $prefixList)
    {
        $this->bucketName = $bucketName;
        $this->prefix = $prefix;
        $this->keyMarker = $keyMarker;
        $this->nextKeyMarker = $nextKeyMarker;
        $this->versionIdMarker = $versionIdMarker;
        $this->nextVersionIdMarker = $nextVersionIdMarker;
        $this->maxKeys = $maxKeys;
        $this->delimiter = $delimiter;
        $this->isTruncated = $isTruncated;
        $this->objectVersionList = $objectversionList;
        $this->deleteMarkerList = $deleteMarkerList;
        $this->prefixList = $prefixList;
    }

    


    public function getBucketName()
    {
        return $this->bucketName;
    }

    


    public function getPrefix()
    {
        return $this->prefix;
    }

    


    public function getKeyMarker()
    {
        return $this->keyMarker;
    }

    


    public function getNextKeyMarker()
    {
        return $this->nextKeyMarker;
    }

    


    public function getVersionIdMarker()
    {
        return $this->versionIdMarker;
    }

    


    public function getNextVersionIdMarker()
    {
        return $this->nextVersionIdMarker;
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

    




    public function getObjectVersionList()
    {
        return $this->objectVersionList;
    }

    




    public function getDeleteMarkerList()
    {
        return $this->deleteMarkerList;
    }

    




    public function getPrefixList()
    {
        return $this->prefixList;
    }

    private $bucketName = "";
    private $prefix = "";
    private $keyMarker = "";
    private $nextKeyMarker = "";
    private $versionIdmarker = "";
    private $nextVersionIdMarker = "";
    private $maxKeys = 0;
    private $delimiter = "";
    private $isTruncated = null;
    private $objectVersionList = array();
    private $deleteMarkerList = array();
    private $prefixList = array();
}