<?php

namespace OSS\Model;








class CnameTokenInfo
{
    




    public function getBucket()
    {
        return $this->bucket;
    }

    




    public function getCname()
    {
        return $this->cname;
    }

    




    public function getToken()
    {
        return $this->token;
    }

    




    public function getExpireTime()
    {
        return $this->expireTime;
    }

    






    public function parseFromXml($strXml)
    {
        $xml = simplexml_load_string($strXml);
        if (isset($xml->Bucket) ) {
            $this->bucket = strval($xml->Bucket);
        }
        if (isset($xml->Cname) ) {
            $this->cname = strval($xml->Cname);
        }
        if (isset($xml->Token) ) {
            $this->token = strval($xml->Token);
        }
        if (isset($xml->ExpireTime) ) {
            $this->expireTime = strval($xml->ExpireTime);
        }
    }
    
    




    private $bucket;
    




    private $cname;

    




    private $token;

    




    private $expireTime;

}