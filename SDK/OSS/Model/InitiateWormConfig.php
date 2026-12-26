<?php

namespace OSS\Model;


use OSS\Core\OssException;






class InitiateWormConfig implements XmlConfig
{
    



    public function __construct($day = null)
    {
        $this->day = $day;
    }

    






    public function parseFromXml($strXml)
    {
        throw new OssException("Not implemented.");
    }

    




    public function serializeToXml()
    {
        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><InitiateWormConfiguration></InitiateWormConfiguration>');
        if (isset($this->day)) {
            $xml->addChild('RetentionPeriodInDays', $this->day);
        }
        return $xml->asXML();
    }

    public function __toString()
    {
        return $this->serializeToXml();
    }

    


    public function getDay()
    {
        return $this->day;
    }

    private $day = 0;
}