<?php

namespace OSS\Result;

use OSS\Model\CnameTokenInfo;

class CreateBucketCnameTokenResult extends Result
{
    


    protected function parseDataFromResponse()
    {
        $content = $this->rawResponse->body;
        $info = new CnameTokenInfo();
        $info->parseFromXml($content);
        return $info;
    }
}