<?php

namespace OSS\Result;


use OSS\Model\RequestPaymentConfig;





class GetBucketRequestPaymentResult extends Result
{
    




    protected function parseDataFromResponse()
    {
        $content = $this->rawResponse->body;
        $config = new RequestPaymentConfig();
        $config->parseFromXml($content);
        return $config->getPayer();
    }
}
