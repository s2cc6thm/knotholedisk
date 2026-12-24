<?php


namespace OSS\Credentials;

use OSS\Core\OssException;





class Credentials
{
    private $key;
    private $secret;
    private $token;

    







    public function __construct($key, $secret, $token = null)
    {
        if (empty($key)) {
            throw new OssException("access key id is empty");
        }
        if (empty($secret)) {
            throw new OssException("access key secret is empty");
        }
        $this->key = trim($key);
        $this->secret = trim($secret);
        $this->token = $token;
    }


    


    public function getAccessKeyId()
    {
        return $this->key;
    }

    


    public function getAccessKeySecret()
    {
        return $this->secret;
    }

    


    public function getSecurityToken()
    {
        return $this->token;
    }
}
