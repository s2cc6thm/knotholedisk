<?php
namespace OSS\Credentials;





class StaticCredentialsProvider implements CredentialsProvider
{

    


    private $credentials;
    







    public function __construct($key, $secret, $token = null)
    {
        $this->credentials = new Credentials($key, $secret, $token);
    }

    


    public function getCredentials()
    {
        return $this->credentials;
    }
}
